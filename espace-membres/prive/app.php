<?php
declare(strict_types=1);

const ESPACES = ['epc' => 'EPC & Manuels', 'academy' => 'Academy', 'noelys' => 'Noélys'];
const JOUR = 86400;
define('DONNEES', getenv('ESPACE_DONNEES') ?: __DIR__ . '/donnees');
define('CONTENU', getenv('ESPACE_CONTENU') ?: __DIR__ . '/contenu');

$config = require __DIR__ . '/config.php';
if (getenv('ESPACE_ADRESSE')) $config['adresse'] = getenv('ESPACE_ADRESSE');

ini_set('display_errors', '0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow');

// ---------- Outils ----------

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function champ(string $nom, int $max = 200): string {
    $v = $_POST[$nom] ?? '';
    return is_string($v) ? mb_substr(trim(preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', ' ', $v) ?? ''), 0, $max) : '';
}

function aller(string $chemin): never { header('Location: ' . $chemin, true, 303); exit; }

function bdd(): PDO {
    static $b = null;
    if ($b) return $b;
    if (!extension_loaded('pdo_sqlite')) arret(500, "L'extension PHP « pdo_sqlite » n'est pas activée chez l'hébergeur.");
    if (!is_dir(DONNEES)) mkdir(DONNEES, 0700, true);
    $b = new PDO('sqlite:' . DONNEES . '/espace.db', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $b->exec('PRAGMA busy_timeout=5000');
    $b->exec("CREATE TABLE IF NOT EXISTS comptes(id INTEGER PRIMARY KEY, email TEXT UNIQUE NOT NULL, nom TEXT NOT NULL,
        societe TEXT NOT NULL DEFAULT '', tel TEXT NOT NULL DEFAULT '', admin INTEGER NOT NULL DEFAULT 0,
        identifiant TEXT UNIQUE, mdp TEXT, version INTEGER NOT NULL DEFAULT 1,
        epc INTEGER NOT NULL DEFAULT 0, academy INTEGER NOT NULL DEFAULT 0, noelys INTEGER NOT NULL DEFAULT 0,
        actif INTEGER NOT NULL DEFAULT 1, cree INTEGER NOT NULL, vu INTEGER);
      CREATE TABLE IF NOT EXISTS demandes(id INTEGER PRIMARY KEY, email TEXT NOT NULL, nom TEXT NOT NULL, societe TEXT NOT NULL,
        tel TEXT NOT NULL, motif TEXT NOT NULL, epc INTEGER NOT NULL, academy INTEGER NOT NULL, noelys INTEGER NOT NULL,
        etat TEXT NOT NULL DEFAULT 'attente', cree INTEGER NOT NULL, traite INTEGER);
      CREATE UNIQUE INDEX IF NOT EXISTS une_attente ON demandes(email) WHERE etat='attente';
      CREATE TABLE IF NOT EXISTS liens(empreinte TEXT PRIMARY KEY, compte INTEGER NOT NULL, usage TEXT NOT NULL, expire INTEGER NOT NULL);
      CREATE TABLE IF NOT EXISTS essais(cle TEXT NOT NULL, quand INTEGER NOT NULL)");
    return $b;
}

function sql(string $q, array $p = []): PDOStatement { $s = bdd()->prepare($q); $s->execute($p); return $s; }
function ligne(string $q, array $p = []): ?array { return sql($q, $p)->fetch() ?: null; }

/** Vrai si la limite est atteinte. Chaque appel compte pour un essai. */
function trop(string $sujet, int $max, int $secondes): bool {
    $cle = hash('sha256', $sujet);
    sql('DELETE FROM essais WHERE quand < ?', [time() - JOUR]);
    sql('INSERT INTO essais VALUES(?,?)', [$cle, time()]);
    return (int)sql('SELECT COUNT(*) FROM essais WHERE cle=? AND quand>?', [$cle, time() - $secondes])->fetchColumn() > $max;
}
function ip(): string { return $_SERVER['REMOTE_ADDR'] ?? ''; }

function courriel(string $a, string $sujet, string $texte): bool {
    global $config;
    if (getenv('ESPACE_COURRIELS')) // essais : écrit au lieu d'envoyer
        return (bool)file_put_contents(getenv('ESPACE_COURRIELS'), "A: $a\nSujet: $sujet\n$texte\n---\n", FILE_APPEND);
    $entetes = ['From' => 'Katapulse <' . $config['expediteur'] . '>', 'MIME-Version' => '1.0',
        'Content-Type' => 'text/plain; charset=UTF-8', 'Content-Transfer-Encoding' => '8bit'];
    return @mail($a, mb_encode_mimeheader($sujet, 'UTF-8'), $texte, $entetes);
}

/** Lien personnel à usage unique : « mot-de-passe » pour le choisir, « entrer » pour se connecter sans mot de passe. */
function lien(int $compte, int $duree, string $usage = 'mot-de-passe'): string {
    global $config;
    $jeton = bin2hex(random_bytes(32));
    sql('DELETE FROM liens WHERE (compte=? AND usage=?) OR expire<?', [$compte, $usage, time()]);
    sql('INSERT INTO liens VALUES(?,?,?,?)', [hash('sha256', $jeton), $compte, $usage, time() + $duree]);
    return $config['adresse'] . "/$usage?jeton=" . $jeton;
}

function compteDuLien(string $jeton, string $usage): ?array {
    return ligne('SELECT c.* FROM liens l JOIN comptes c ON c.id=l.compte WHERE l.empreinte=? AND l.usage=? AND l.expire>? AND c.actif=1',
        [hash('sha256', $jeton), $usage, time()]);
}

/** Envoie un lien d'entrée valable 15 minutes. Celui de l'administrateur est aussi lisible chez l'hébergeur, si l'e-mail se perd. */
function envoyerEntree(array $c): void {
    $l = lien($c['id'], 900, 'entrer');
    if ($c['admin']) { $f = DONNEES . '/LIEN-ADMINISTRATEUR.txt'; file_put_contents($f, $l); chmod($f, 0600); }
    courriel($c['email'], 'Votre lien de connexion Katapulse', "Bonjour {$c['nom']},\n\nPour entrer, ouvrez ce lien dans les 15 minutes :\n$l\n\nSi vous n’avez rien demandé, ignorez ce message.");
}

// ---------- Session ----------

function session(): void {
    global $config;
    session_name('katapulse_espace');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => str_starts_with($config['adresse'], 'https://')]);
    ini_set('session.use_strict_mode', '1');
    if (!is_dir(DONNEES . '/sessions')) mkdir(DONNEES . '/sessions', 0700, true);
    session_save_path(DONNEES . '/sessions');
    ini_set('session.gc_maxlifetime', '28800');
    ini_set('session.gc_probability', '1');
    session_start();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

/** Compte connecté, relu à chaque page : un accès retiré cesse aussitôt. */
function moi(): ?array {
    static $m = false;
    if ($m !== false) return $m;
    $m = null;
    if (isset($_SESSION['compte'])) {
        $c = ligne('SELECT * FROM comptes WHERE id=? AND actif=1', [$_SESSION['compte']]);
        if ($c && $c['version'] === $_SESSION['version'] && time() - $_SESSION['depuis'] < 28800) $m = $c;
        else unset($_SESSION['compte']);
    }
    return $m;
}

function ouvrir(array $c): void {
    session_regenerate_id(true);
    $_SESSION['compte'] = $c['id']; $_SESSION['version'] = $c['version']; $_SESSION['depuis'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    sql('UPDATE comptes SET vu=? WHERE id=?', [time(), $c['id']]);
}

function jeton(): string { return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">'; }

function exigerAdmin(): array {
    $m = moi();
    if (!$m) aller('/connexion');
    if (!$m['admin']) arret(403, 'Cette page est réservée à l’administrateur.');
    return $m;
}

// ---------- Pages ----------

function page(string $titre, string $corps, bool $large = false): never {
    global $config;
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    $m = session_status() === PHP_SESSION_ACTIVE ? moi() : null;
    $menu = '<a href="' . e($config['site']) . '">Site Katapulse</a>';
    if ($m) {
        $menu .= '<a href="/">Mes espaces</a>';
        if ($m['admin']) {
            $n = (int)sql("SELECT COUNT(*) FROM demandes WHERE etat='attente'")->fetchColumn();
            $menu .= '<a href="/admin">Demandes et comptes' . ($n ? " <b class=nb>$n</b>" : '') . '</a>';
        }
        $menu .= '<form method="post" action="/deconnexion">' . jeton() . '<button class="lien">Se déconnecter</button></form>';
    } else $menu .= '<a href="/demande">Demander un accès</a><a href="/connexion">Se connecter</a>';
    $info = '';
    if (isset($_SESSION['info'])) { $info = '<div class="info" role="status">' . $_SESSION['info'] . '</div>'; unset($_SESSION['info']); }
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'
        . e($titre) . ' · Katapulse</title><link rel="icon" href="/favicon.png"><link rel="stylesheet" href="/style.css"></head><body><header><a href="/"><img src="/logo.svg" alt="Katapulse"></a><nav>'
        . $menu . '</nav></header><main class="' . ($large ? 'large' : '') . '"><h1>' . e($titre) . '</h1>' . $info . $corps . '</main></body></html>';
    exit;
}

function arret(int $code, string $texte): never {
    http_response_code($code);
    page($code === 404 ? 'Page introuvable' : 'Accès impossible', '<p>' . e($texte) . '</p><p><a class="btn" href="/">Retour</a></p>');
}

function saisie(string $nom, string $label, string $type = 'text', string $plus = 'required'): string {
    $v = $type === 'password' ? '' : ' value="' . e(champ($nom)) . '"';
    return "<label>$label<input type=\"$type\" name=\"$nom\" maxlength=200$v $plus></label>";
}

function cases(array $coche): string {
    $h = '';
    foreach (ESPACES as $k => $t) $h .= '<label class="case"><input type="checkbox" name="' . $k . '" value="1"' . (!empty($coche[$k]) ? ' checked' : '') . '> ' . e($t) . '</label>';
    return $h;
}

function motDePasseValide(string $a, string $b): ?string {
    if (mb_strlen($a) < 10) return 'Le mot de passe doit contenir au moins 10 caractères.';
    if (strlen($a) > 72) return 'Ce mot de passe est trop long.';
    return $a === $b ? null : 'Les deux mots de passe sont différents.';
}
function brut(string $nom): string { $v = $_POST[$nom] ?? ''; return is_string($v) ? $v : ''; }
function erreur(?string $t): string { return $t ? '<div class="erreur" role="alert">' . e($t) . '</div>' : ''; }
function jour(?int $t): string { return $t ? date('d/m/Y', $t) : 'jamais'; }

// ---------- Contenu réservé ----------

/** Éléments d'un espace : liste.json s'il existe, sinon les fichiers du dossier. */
function elements(string $espace): array {
    $d = CONTENU . '/' . $espace;
    if (is_file("$d/liste.json")) {
        $l = json_decode((string)file_get_contents("$d/liste.json"), true);
        return is_array($l) ? array_values(array_filter($l, fn($x) => isset($x['fichier'], $x['titre']) && is_file("$d/" . $x['fichier']))) : [];
    }
    $r = [];
    foreach (glob("$d/*") ?: [] as $f)
        if (is_file($f)) $r[] = ['fichier' => basename($f), 'titre' => str_replace('_', ' ', pathinfo($f, PATHINFO_FILENAME))];
    return $r;
}

function envoyerFichier(string $espace, string $chemin): never {
    $m = moi();
    if (!$m) aller('/connexion');
    if (!isset(ESPACES[$espace]) || (!$m['admin'] && !$m[$espace])) arret(403, 'Votre compte ne donne pas accès à cet espace.');
    $racine = realpath(CONTENU . '/' . $espace);
    $f = str_contains($chemin, "\0") ? false : realpath("$racine/$chemin");
    if (!$racine || !$f || !str_starts_with($f, $racine . DIRECTORY_SEPARATOR) || !is_file($f)
        || preg_match('~(^|/)\.|\.(php\d?|phtml|phar)$~i', $chemin) || basename($f) === 'liste.json') arret(404, 'Ce document n’existe pas.');
    session_write_close();
    $types = ['html' => 'text/html; charset=UTF-8', 'pdf' => 'application/pdf', 'js' => 'text/javascript; charset=UTF-8', 'css' => 'text/css; charset=UTF-8',
        'json' => 'application/json', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'webp' => 'image/webp',
        'mp4' => 'video/mp4', 'mp3' => 'audio/mpeg', 'woff2' => 'font/woff2'];
    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
    $taille = filesize($f);
    $marque = '"' . md5($f . filemtime($f) . $taille) . '"';
    header('Cache-Control: private, no-cache');
    header("ETag: $marque");
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $marque) { http_response_code(304); exit; }
    header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
    if (!isset($types[$ext])) header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode(basename($f)));
    header('Accept-Ranges: bytes');
    $de = 0; $a = $taille - 1;
    if (preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'] ?? '', $r) && $r[1] . $r[2] !== '') {
        if ($r[1] === '') $de = max(0, $taille - (int)$r[2]);
        else { $de = (int)$r[1]; if ($r[2] !== '') $a = min($a, (int)$r[2]); }
        if ($de > $a) { http_response_code(416); header("Content-Range: bytes */$taille"); exit; }
        http_response_code(206);
        header("Content-Range: bytes $de-$a/$taille");
    }
    header('Content-Length: ' . ($a - $de + 1));
    if ($_SERVER['REQUEST_METHOD'] === 'HEAD') exit;
    while (ob_get_level()) ob_end_clean();
    set_time_limit(0);
    $h = fopen($f, 'rb'); fseek($h, $de);
    for ($reste = $a - $de + 1; $reste > 0 && !connection_aborted(); $reste -= strlen($bloc)) {
        $bloc = fread($h, min(262144, $reste));
        if ($bloc === false || $bloc === '') break;
        echo $bloc; flush();
    }
    exit;
}

// ---------- Aiguillage ----------

session();
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$chemin = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($post && !hash_equals($_SESSION['csrf'], brut('csrf'))) arret(400, 'La page a expiré. Revenez en arrière, rechargez-la et recommencez.');

// Premier accès : création du compte administrateur, avec un code lisible seulement chez l'hébergeur.
if (!ligne('SELECT id FROM comptes WHERE admin=1')) {
    $fc = DONNEES . '/CODE-INSTALLATION.txt';
    if (!is_file($fc)) { file_put_contents($fc, bin2hex(random_bytes(8))); chmod($fc, 0600); }
    $err = null;
    if ($post && $chemin === '/installation') {
        $email = mb_strtolower(champ('email'));
        if (trop('installation' . ip(), 10, 3600)) $err = 'Trop d’essais. Réessayez dans une heure.';
        elseif (!hash_equals(trim((string)file_get_contents($fc)), champ('code'))) $err = 'Ce code ne correspond pas.';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Cette adresse e-mail n’est pas valide.';
        elseif (!preg_match('/^[a-z0-9._-]{4,40}$/', mb_strtolower(champ('identifiant')))) $err = 'L’identifiant doit contenir 4 à 40 lettres ou chiffres, sans espace.';
        else {
            sql('INSERT INTO comptes(email,identifiant,nom,admin,epc,academy,noelys,cree) VALUES(?,?,?,1,1,1,1,?)',
                [$email, mb_strtolower(champ('identifiant')), champ('nom') ?: 'Administrateur', time()]);
            unlink($fc);
            ouvrir(ligne('SELECT * FROM comptes WHERE admin=1'));
            aller('/admin');
        }
    }
    page('Créer le compte administrateur', '<p>Le code se trouve chez votre hébergeur, dans le fichier <b>prive/donnees/CODE-INSTALLATION.txt</b>.</p>'
        . erreur($err) . '<form method="post" action="/installation">' . jeton() . saisie('code', 'Code d’installation', 'text', 'required autocomplete="off"')
        . saisie('nom', 'Votre nom') . saisie('email', 'Votre e-mail (il recevra les demandes)', 'email')
        . saisie('identifiant', 'Votre identifiant de connexion') . '<button class="btn">Créer le compte</button></form><p class="note">Pas de mot de passe : vous tapez votre identifiant, puis vous ouvrez le lien reçu par e-mail.</p>');
}

if (preg_match('~^/fichier/([a-z]+)/(.+)$~', $chemin, $r)) envoyerFichier($r[1], $r[2]);

switch ($chemin) {

case '/':
    $m = moi();
    if (!$m) page('Espaces réservés', '<p>Les espaces <b>EPC &amp; Manuels</b>, <b>Academy</b> et <b>Noélys</b> sont ouverts aux personnes autorisées par Katapulse.</p><p class="boutons"><a class="btn" href="/demande">Demander un accès</a><a class="btn clair" href="/connexion">Se connecter</a></p>');
    $h = '';
    foreach (ESPACES as $k => $t) {
        $ok = $m['admin'] || $m[$k];
        $h .= '<section class="carte"><h2>' . e($t) . '</h2>' . ($ok ? '<p><a class="btn" href="/espace/' . $k . '">Ouvrir</a></p>'
            : '<p>Vous n’avez pas encore accès à cet espace.</p><p><a class="btn clair" href="/demande?espace=' . $k . '">Demander un accès</a></p>') . '</section>';
    }
    page('Bonjour ' . $m['nom'], '<div class="grille">' . $h . '</div>', true);

case '/espace/epc': case '/espace/academy': case '/espace/noelys':
    $k = substr($chemin, 8);
    $m = moi();
    if (!$m) aller('/connexion');
    if (!$m['admin'] && !$m[$k]) arret(403, 'Votre compte ne donne pas accès à cet espace.');
    if ($k === 'noelys') page('Noélys', empty($config['noelys']) ? '<p>Le portail Noélys n’est pas encore en ligne.</p>'
        : '<p><a class="btn" href="' . e($config['noelys']) . '" target="_blank" rel="noopener">Ouvrir le portail Noélys</a></p>');
    $h = '';
    foreach (elements($k) as $x) {
        $url = "/fichier/$k/" . implode('/', array_map('rawurlencode', explode('/', $x['fichier'])));
        $h .= '<section class="carte"><h2>' . e($x['titre']) . '</h2>' . (empty($x['texte']) ? '' : '<p>' . e($x['texte']) . '</p>')
            . '<p><a class="btn" href="' . e($url) . '" target="_blank" rel="noopener">Ouvrir</a> <span class="note">'
            . number_format(filesize(CONTENU . "/$k/" . $x['fichier']) / 1048576, 1, ',', ' ') . ' Mo</span></p></section>';
    }
    page(ESPACES[$k], $h ? '<div class="grille">' . $h . '</div>' : '<p>Aucun document n’est encore disponible ici.</p>', true);

case '/demande':
    $err = null;
    if ($post) {
        $email = mb_strtolower(champ('email'));
        $d = array_map(fn($k) => (int)(brut($k) === '1'), array_combine(array_keys(ESPACES), array_keys(ESPACES)));
        if (brut('site_web') !== '') aller('/demande-envoyee'); // piège à robots
        if (trop('demande' . ip(), 5, 3600)) $err = 'Trop de demandes envoyées. Réessayez dans une heure.';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Cette adresse e-mail n’est pas valide.';
        elseif (champ('nom') === '' || champ('motif') === '') $err = 'Indiquez votre nom et la raison de votre demande.';
        elseif (!array_sum($d)) $err = 'Choisissez au moins un espace.';
        else {
            // Une seule demande en attente par adresse ; la réponse affichée reste la même.
            $s = sql('INSERT OR IGNORE INTO demandes(email,nom,societe,tel,motif,epc,academy,noelys,cree) VALUES(?,?,?,?,?,?,?,?,?)',
                [$email, champ('nom'), champ('societe'), champ('tel', 40), champ('motif', 1000), $d['epc'], $d['academy'], $d['noelys'], time()]);
            if ($s->rowCount())
                foreach (sql('SELECT email FROM comptes WHERE admin=1 AND actif=1')->fetchAll() as $a)
                    courriel($a['email'], 'Nouvelle demande d’accès', "Une personne demande un accès aux espaces réservés de Katapulse.\n\nNom : " . champ('nom')
                        . "\nSociété : " . champ('societe') . "\nE-mail : $email\nEspaces : " . implode(', ', array_intersect_key(ESPACES, array_filter($d)))
                        . "\nRaison : " . champ('motif', 1000) . "\n\nPour accepter ou refuser : " . $config['adresse'] . '/admin');
            aller('/demande-envoyee');
        }
    }
    $veut = $post ? $_POST : [is_string($_GET['espace'] ?? null) ? $_GET['espace'] : '' => 1];
    page('Demander un accès', '<p>Katapulse étudie chaque demande. Si elle est acceptée, vous recevez un lien pour choisir votre mot de passe.</p>' . erreur($err)
        . '<form method="post">' . jeton() . '<fieldset><legend>Espace demandé</legend>' . cases($veut) . '</fieldset>'
        . saisie('nom', 'Nom et prénom', 'text', 'required autocomplete="name"') . saisie('societe', 'Société (facultatif)', 'text', 'autocomplete="organization"')
        . saisie('email', 'E-mail', 'email', 'required autocomplete="email"') . saisie('tel', 'Téléphone ou WhatsApp (facultatif)', 'tel', 'autocomplete="tel"')
        . '<label>Raison de votre demande<textarea name="motif" rows="4" maxlength="1000" required>' . e(champ('motif', 1000)) . '</textarea></label>'
        . '<div class="piege" aria-hidden="true"><label>Ne pas remplir<input name="site_web" tabindex="-1" autocomplete="off"></label></div>'
        . '<button class="btn">Envoyer la demande</button><p class="note">Ces informations servent à étudier votre demande et à gérer votre accès. <a href="' . e($config['site']) . '/confidentialite.html">Confidentialité</a></p></form>');

case '/demande-envoyee':
    page('Demande envoyée', '<p>Katapulse va étudier votre demande et vous répondra par e-mail.</p>');

case '/connexion':
    if (moi()) aller('/');
    $err = null;
    if ($post) {
        $email = mb_strtolower(champ('email')); // e-mail ou identifiant
        if (trop('co' . ip() . $email, 6, 900) || trop('co' . ip(), 30, 900)) $err = 'Trop d’essais. Réessayez dans 15 minutes.';
        else {
            $c = ligne('SELECT * FROM comptes WHERE (email=? OR identifiant=?) AND actif=1', [$email, $email]);
            if (brut('mdp') === '') { // sans mot de passe : lien par e-mail, et même réponse que le compte existe ou non
                if ($c && !trop('entree' . $c['id'], 5, 3600)) envoyerEntree($c);
                $_SESSION['info'] = 'Si un compte existe, un lien de connexion vient d’être envoyé à son adresse e-mail. Il est valable 15 minutes.';
                aller('/connexion');
            }
            // Même durée de calcul que le compte existe ou non.
            $ok = password_verify(brut('mdp'), $c['mdp'] ?? '$2y$10$D75vK9Fvq5NRdm5hNhh/sOvzgA4LSIRI6.hQEh0p3F7vIJqNtRxhW');
            if ($ok && $c && $c['mdp']) { ouvrir($c); aller($c['admin'] ? '/admin' : '/'); }
            $err = 'Identifiant ou mot de passe incorrect.';
        }
    }
    page('Se connecter', erreur($err) . '<form method="post">' . jeton() . saisie('email', 'E-mail ou identifiant', 'text', 'required autocomplete="username" autocapitalize="none" spellcheck="false"')
        . saisie('mdp', 'Mot de passe (laisser vide pour recevoir un lien par e-mail)', 'password', 'autocomplete="current-password"') . '<button class="btn">Se connecter</button></form>'
        . '<p><a href="/oubli">Mot de passe oublié</a> · <a href="/demande">Demander un accès</a></p>');

case '/entrer':
    // Le lien affiche un bouton : un antivirus qui ouvre le lien ne le consomme pas.
    $j = $post ? brut('jeton') : (is_string($_GET['jeton'] ?? null) ? $_GET['jeton'] : '');
    header('Referrer-Policy: no-referrer');
    $c = compteDuLien($j, 'entrer');
    if (!$c) arret(403, 'Ce lien a expiré ou a déjà servi. Demandez-en un nouveau sur la page de connexion.');
    if ($post) {
        if (!sql('DELETE FROM liens WHERE empreinte=?', [hash('sha256', $j)])->rowCount()) arret(403, 'Ce lien a déjà servi.');
        if ($c['admin']) @unlink(DONNEES . '/LIEN-ADMINISTRATEUR.txt');
        ouvrir($c);
        aller($c['admin'] ? '/admin' : '/');
    }
    page('Entrer', '<p>Compte : <b>' . e($c['nom']) . '</b></p><form method="post" action="/entrer">' . jeton() . '<input type="hidden" name="jeton" value="' . e($j) . '"><button class="btn">Entrer</button></form>');

case '/deconnexion':
    if (!$post) aller('/');
    $_SESSION = []; session_destroy(); aller('/connexion');

case '/oubli':
    if ($post) {
        $email = mb_strtolower(champ('email'));
        if (!trop('oubli' . ip(), 5, 3600) && ($c = ligne('SELECT * FROM comptes WHERE email=? AND actif=1 AND admin=0', [$email])))
            courriel($c['email'], 'Votre mot de passe Katapulse', "Bonjour {$c['nom']},\n\nPour choisir un nouveau mot de passe, ouvrez ce lien dans l’heure :\n"
                . lien($c['id'], 3600) . "\n\nSi vous n’avez rien demandé, ignorez ce message.");
        $_SESSION['info'] = 'Si un compte existe à cette adresse, un lien vient d’y être envoyé.';
        aller('/connexion');
    }
    page('Mot de passe oublié', '<form method="post">' . jeton() . saisie('email', 'E-mail de votre compte', 'email') . '<button class="btn">Recevoir un lien</button></form>');

case '/mot-de-passe':
    $j = $post ? brut('jeton') : (is_string($_GET['jeton'] ?? null) ? $_GET['jeton'] : '');
    header('Referrer-Policy: no-referrer');
    $c = compteDuLien($j, 'mot-de-passe');
    if (!$c) arret(403, 'Ce lien a expiré ou a déjà servi. Demandez-en un nouveau avec « Mot de passe oublié ».');
    $err = null;
    if ($post && !($err = motDePasseValide(brut('mdp'), brut('mdp2')))) {
        sql('UPDATE comptes SET mdp=?, version=version+1 WHERE id=?', [password_hash(brut('mdp'), PASSWORD_DEFAULT), $c['id']]);
        sql('DELETE FROM liens WHERE compte=?', [$c['id']]);
        ouvrir(ligne('SELECT * FROM comptes WHERE id=?', [$c['id']]));
        aller('/');
    }
    page('Choisir votre mot de passe', '<p>Compte : <b>' . e($c['email']) . '</b></p>' . erreur($err) . '<form method="post" action="/mot-de-passe">' . jeton() . '<input type="hidden" name="jeton" value="' . e($j) . '">'
        . saisie('mdp', 'Mot de passe (10 caractères au moins)', 'password', 'required autocomplete="new-password"')
        . saisie('mdp2', 'Répéter le mot de passe', 'password', 'required autocomplete="new-password"') . '<button class="btn">Enregistrer</button></form>');

case '/admin':
    exigerAdmin();
    $h = '<h2>Demandes à étudier</h2>';
    $att = sql("SELECT * FROM demandes WHERE etat='attente' ORDER BY cree")->fetchAll();
    if (!$att) $h .= '<p>Aucune demande en attente.</p>';
    foreach ($att as $d)
        $h .= '<section class="carte"><h3>' . e($d['nom']) . ($d['societe'] ? ' · ' . e($d['societe']) : '') . '</h3><p>' . e($d['email']) . ($d['tel'] ? ' · ' . e($d['tel']) : '')
            . ' · le ' . jour($d['cree']) . '</p><p class="motif">' . nl2br(e($d['motif'])) . '</p><form method="post" action="/admin/demande">' . jeton()
            . '<input type="hidden" name="id" value="' . $d['id'] . '"><fieldset><legend>Ouvrir l’accès à</legend>' . cases($d)
            . '</fieldset><div class="boutons"><button class="btn" name="choix" value="accepter">Accepter</button><button class="btn clair" name="choix" value="refuser">Refuser</button></div></form></section>';
    $h .= '<h2>Comptes ouverts</h2>';
    $comptes = sql('SELECT * FROM comptes WHERE admin=0 ORDER BY actif DESC, nom')->fetchAll();
    if (!$comptes) $h .= '<p>Personne n’a encore d’accès.</p>';
    foreach ($comptes as $c)
        $h .= '<section class="carte' . ($c['actif'] ? '' : ' inactif') . '"><h3>' . e($c['nom']) . ($c['societe'] ? ' · ' . e($c['societe']) : '') . ($c['actif'] ? '' : ' (suspendu)') . '</h3><p>' . e($c['email'])
            . ' · dernière connexion : ' . jour($c['vu']) . ($c['mdp'] ? '' : ' · mot de passe pas encore choisi') . '</p><form method="post" action="/admin/compte">' . jeton()
            . '<input type="hidden" name="id" value="' . $c['id'] . '"><fieldset><legend>Accès</legend>' . cases($c) . '</fieldset><div class="boutons"><button class="btn" name="choix" value="enregistrer">Enregistrer</button>'
            . '<button class="btn clair" name="choix" value="' . ($c['actif'] ? 'suspendre">Suspendre' : 'retablir">Rétablir') . '</button>'
            . ($c['actif'] ? '<button class="btn clair" name="choix" value="lien">Nouveau lien de mot de passe</button>' : '<button class="btn danger" name="choix" value="supprimer">Supprimer définitivement</button>') . '</div></form></section>';
    page('Demandes et comptes', $h, true);

case '/admin/demande':
    exigerAdmin();
    if (!$post) aller('/admin');
    $d = ligne("SELECT * FROM demandes WHERE id=? AND etat='attente'", [(int)brut('id')]);
    if (!$d) { $_SESSION['info'] = 'Cette demande a déjà été traitée.'; aller('/admin'); }
    if (brut('choix') === 'refuser') {
        sql("UPDATE demandes SET etat='refusee', traite=? WHERE id=?", [time(), $d['id']]);
        $ok = courriel($d['email'], 'Votre demande d’accès', "Bonjour {$d['nom']},\n\nKatapulse ne peut pas donner suite à votre demande d’accès.\n\nPour en parler : " . $config['site'] . '/contact.html');
        $_SESSION['info'] = 'Demande refusée. ' . ($ok ? 'La personne est prévenue par e-mail.' : 'L’e-mail n’est pas parti : prévenez la personne vous-même.');
        aller('/admin');
    }
    if (brut('choix') !== 'accepter') aller('/admin');
    $epc = (int)(brut('epc') === '1'); $ac = (int)(brut('academy') === '1'); $no = (int)(brut('noelys') === '1');
    if (!$epc && !$ac && !$no) { $_SESSION['info'] = 'Cochez au moins un espace pour accepter la demande.'; aller('/admin'); }
    bdd()->beginTransaction();
    sql('INSERT INTO comptes(email,nom,societe,tel,epc,academy,noelys,cree) VALUES(?,?,?,?,?,?,?,?)
         ON CONFLICT(email) DO UPDATE SET epc=MAX(epc,excluded.epc), academy=MAX(academy,excluded.academy), noelys=MAX(noelys,excluded.noelys), actif=1', [$d['email'], $d['nom'], $d['societe'], $d['tel'], $epc, $ac, $no, time()]);
    sql("UPDATE demandes SET etat='acceptee', traite=? WHERE id=?", [time(), $d['id']]);
    $c = ligne('SELECT * FROM comptes WHERE email=?', [$d['email']]);
    $l = $c['mdp'] || $c['admin'] ? null : lien($c['id'], 7 * JOUR);
    bdd()->commit();
    $ok = courriel($c['email'], 'Votre accès Katapulse est ouvert', "Bonjour {$c['nom']},\n\nVotre demande d’accès est acceptée.\n\n"
        . ($l ? "Choisissez votre mot de passe avec ce lien, valable 7 jours :\n$l" : "Connectez-vous ici :\n" . $config['adresse'] . '/connexion'));
    $_SESSION['info'] = 'Accès ouvert pour ' . e($c['nom']) . '. ' . ($ok ? 'Un e-mail lui a été envoyé.' : 'L’e-mail n’est pas parti.')
        . ($l ? ' Vous pouvez aussi lui transmettre ce lien vous-même, par WhatsApp par exemple :<code>' . e($l) . '</code>' : '');
    aller('/admin');

case '/admin/compte':
    exigerAdmin();
    if (!$post) aller('/admin');
    $c = ligne('SELECT * FROM comptes WHERE id=? AND admin=0', [(int)brut('id')]);
    if (!$c) aller('/admin');
    $info = 'Modification enregistrée.';
    switch (brut('choix')) {
        case 'enregistrer': sql('UPDATE comptes SET epc=?, academy=?, noelys=? WHERE id=?', [(int)(brut('epc') === '1'), (int)(brut('academy') === '1'), (int)(brut('noelys') === '1'), $c['id']]); break;
        case 'suspendre': sql('UPDATE comptes SET actif=0, version=version+1 WHERE id=?', [$c['id']]); sql('DELETE FROM liens WHERE compte=?', [$c['id']]); $info = 'Compte suspendu.'; break;
        case 'retablir': sql('UPDATE comptes SET actif=1 WHERE id=?', [$c['id']]); $info = 'Compte rétabli.'; break;
        case 'supprimer':
            if ($c['actif']) break;
            sql('DELETE FROM liens WHERE compte=?', [$c['id']]); sql('DELETE FROM demandes WHERE email=?', [$c['email']]); sql('DELETE FROM comptes WHERE id=?', [$c['id']]);
            $info = 'Compte supprimé, avec ses demandes.'; break;
        case 'lien': $info = 'Lien valable 7 jours, à transmettre à ' . e($c['nom']) . ' :<code>' . e(lien($c['id'], 7 * JOUR)) . '</code>'; break;
        default: aller('/admin');
    }
    $_SESSION['info'] = $info;
    aller('/admin');

default:
    arret(404, 'Cette page n’existe pas.');
}
