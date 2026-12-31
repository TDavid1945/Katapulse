"""Essais de l'espace membres : python3 tests/test_espace.py (PHP 8.1+ et pdo_sqlite requis)."""
import http.client, os, pathlib, re, subprocess, tempfile, time, unittest, urllib.parse as u

ICI = pathlib.Path(__file__).resolve().parent.parent
PORT = 8931


class Client:
    def __init__(self): self.temoin = None

    def http(self, methode, chemin, corps=None, entetes=None):
        c = http.client.HTTPConnection("127.0.0.1", PORT, timeout=10)
        h = dict(entetes or {})
        if self.temoin: h["Cookie"] = self.temoin
        if corps is not None:
            corps = u.urlencode(corps); h["Content-Type"] = "application/x-www-form-urlencoded"
        c.request(methode, chemin, corps, h)
        r = c.getresponse(); d = r.read()
        for v in r.headers.get_all("Set-Cookie") or []: self.temoin = v.split(";")[0]
        return r.status, r.headers, d

    def lire(self, chemin, **e): return self.http("GET", chemin, entetes=e)

    def poster(self, chemin, page=None, **champs):
        t = self.lire(page or chemin)[2].decode()
        champs.setdefault("csrf", re.search(r'name="csrf" value="(\w+)"', t)[1])
        return self.http("POST", chemin, champs)


class Essai(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.d = pathlib.Path(tempfile.mkdtemp())
        for k in ("epc", "academy"): (cls.d / "contenu" / k).mkdir(parents=True)
        (cls.d / "contenu/epc/manuel.pdf").write_bytes(b"0123456789")
        (cls.d / "contenu/academy/cours.html").write_text("<p>cours</p>")
        (cls.d / "contenu/secret.txt").write_text("hors espace")
        cls.mails = cls.d / "mails.txt"
        env = dict(os.environ, ESPACE_DONNEES=str(cls.d / "donnees"), ESPACE_CONTENU=str(cls.d / "contenu"),
                   ESPACE_COURRIELS=str(cls.mails), ESPACE_ADRESSE=f"http://127.0.0.1:{PORT}")
        cls.p = subprocess.Popen(["php", "-S", f"127.0.0.1:{PORT}", "-t", str(ICI / "public"), str(ICI / "public/index.php")],
                                 env=env, stdout=subprocess.DEVNULL, stderr=(j := open(cls.d / "journal", "w"))); j.close()
        for _ in range(50):
            try: Client().lire("/"); break
            except OSError: time.sleep(.1)

    @classmethod
    def tearDownClass(cls): cls.p.terminate(); cls.p.wait()

    def vider(self):  # remet les compteurs d'essais à zéro
        import sqlite3
        with sqlite3.connect(self.d / "donnees/espace.db") as b: b.execute("DELETE FROM essais")

    def test_parcours(self):
        # Premier accès : le code est exigé
        admin = Client()
        base = dict(nom="Admin", email="admin@exemple.com", identifiant="Chef-1")
        self.assertIn("code ne correspond pas", admin.poster("/installation", code="faux", **base)[2].decode())
        code = (self.d / "donnees/CODE-INSTALLATION.txt").read_text()
        self.assertEqual(admin.poster("/installation", code=code, **base)[0], 303)
        self.assertFalse((self.d / "donnees/CODE-INSTALLATION.txt").exists())
        self.assertNotIn("installation", admin.lire("/installation")[2].decode().lower())

        # Entrée sans mot de passe : identifiant, puis lien à usage unique
        def liens(): return re.findall(r"/entrer\?jeton=\w+", self.mails.read_text()) if self.mails.exists() else []
        a2 = Client()
        self.assertEqual(a2.poster("/connexion", email="inconnu", mdp="")[1]["Location"], "/connexion")
        self.assertEqual(liens(), [])
        self.assertEqual(a2.poster("/connexion", email="chef-1", mdp="")[1]["Location"], "/connexion")
        self.assertEqual(a2.lire("/admin")[1]["Location"], "/connexion")  # l'identifiant seul n'ouvre rien
        self.assertIn("incorrect", a2.poster("/connexion", email="chef-1", mdp="chef-1")[2].decode())
        l, = liens(); j = l.split("=")[1]
        self.assertIn(j, (self.d / "donnees/LIEN-ADMINISTRATEUR.txt").read_text())
        self.assertEqual(a2.lire(l)[0], 200); self.assertEqual(a2.lire("/admin")[0], 303)  # ouvrir le lien ne le consomme pas
        self.assertEqual(Client().lire(l.replace("entrer", "mot-de-passe"))[0], 403)
        self.assertEqual(a2.poster("/entrer", l, jeton=j)[1]["Location"], "/admin")
        self.assertEqual(a2.lire("/admin")[0], 200)
        self.assertEqual(Client().lire(l)[0], 403)
        self.assertFalse((self.d / "donnees/LIEN-ADMINISTRATEUR.txt").exists())
        self.assertIn("pas encore en ligne", a2.lire("/espace/noelys")[2].decode())

        # Visiteur : rien n'est lisible
        v = Client()
        for c in ("/fichier/epc/manuel.pdf", "/espace/epc", "/espace/noelys", "/admin"):
            s, h, d = v.lire(c); self.assertEqual((s, h["Location"]), (303, "/connexion"), c); self.assertNotIn(b"0123", d)

        # Demande : validée, protégée, une seule en attente
        dem = dict(nom="Awa <script>", email="Awa@exemple.com", societe="Transports", tel="", motif="Formation")
        self.assertEqual(v.poster("/demande", academy="1", csrf="faux", **dem)[0], 400)
        self.assertIn("au moins un espace", v.poster("/demande", **dem)[2].decode())
        for _ in range(2): self.assertEqual(v.poster("/demande", academy="1", **dem)[1]["Location"], "/demande-envoyee")
        self.assertEqual(self.mails.read_text().count("Nouvelle demande"), 1)
        self.assertIn("A: admin@exemple.com", self.mails.read_text())
        t = admin.lire("/admin")[2].decode()
        self.assertEqual(t.count('action="/admin/demande"'), 1)
        self.assertNotIn("<script>", t); self.assertIn("Awa &lt;script&gt;", t)

        # Avant validation, aucune connexion possible
        v.poster("/connexion", email="awa@exemple.com", mdp=""); self.assertEqual(len(liens()), 1)

        # Acceptation par l'administrateur, puis mot de passe par lien à usage unique
        n = re.search(r'name="id" value="(\d+)"', t)[1]
        self.assertEqual(admin.poster("/admin/demande", "/admin", id=n, academy="1", choix="accepter")[0], 303)
        lien = re.search(r"/mot-de-passe\?jeton=\w+", self.mails.read_text())[0]
        jeton = lien.split("=")[1]
        self.assertIn(jeton, admin.lire("/admin")[2].decode())
        awa = Client()
        self.assertIn("au moins 10", awa.poster("/mot-de-passe", lien, jeton=jeton, mdp="court", mdp2="court")[2].decode())
        self.assertEqual(awa.poster("/mot-de-passe", lien, jeton=jeton, mdp="motdepasse-awa", mdp2="motdepasse-awa")[0], 303)
        self.assertEqual(Client().lire(lien)[0], 403)

        # Accès limité à l'espace accordé
        self.assertEqual(awa.lire("/fichier/academy/cours.html")[2], b"<p>cours</p>")
        self.assertEqual(awa.lire("/fichier/epc/manuel.pdf")[0], 403)
        self.assertEqual(awa.lire("/espace/epc")[0], 403)
        self.assertEqual(awa.lire("/espace/noelys")[0], 403)
        self.assertEqual(awa.lire("/admin")[0], 403)
        self.assertEqual(awa.poster("/admin/compte", "/", id="2", epc="1", choix="enregistrer")[0], 403)
        for c in ("../secret.txt", "..%2fsecret.txt", "%2e%2e/epc/manuel.pdf", "../../donnees/espace.db", ".gitkeep", "%00"):
            self.assertEqual(awa.lire("/fichier/academy/" + c)[0], 404, c)

        # Fichiers partiels et cache
        s, h, d = admin.lire("/fichier/epc/manuel.pdf", Range="bytes=2-4")
        self.assertEqual((s, d, h["Content-Range"]), (206, b"234", "bytes 2-4/10"))
        self.assertEqual(admin.lire("/fichier/epc/manuel.pdf", Range="bytes=-3")[2], b"789")
        self.assertEqual(admin.lire("/fichier/epc/manuel.pdf", Range="bytes=20-")[0], 416)
        e = admin.lire("/fichier/epc/manuel.pdf")[1]["ETag"]
        self.assertEqual(admin.lire("/fichier/epc/manuel.pdf", **{"If-None-Match": e})[0], 304)

        # Suspension : effet immédiat, même avec la page déjà ouverte
        admin.poster("/admin/compte", "/admin", id="2", choix="suspendre")
        self.assertEqual(awa.lire("/fichier/academy/cours.html")[1]["Location"], "/connexion")
        self.assertIn("incorrect", awa.poster("/connexion", email="awa@exemple.com", mdp="motdepasse-awa")[2].decode())
        admin.poster("/admin/compte", "/admin", id="2", choix="retablir")
        self.assertEqual(awa.poster("/connexion", email="awa@exemple.com", mdp="motdepasse-awa")[1]["Location"], "/")

        # Le compte administrateur n'est pas modifiable par ce formulaire
        admin.poster("/admin/compte", "/admin", id="1", choix="suspendre")
        self.assertEqual(admin.lire("/admin")[0], 200)

        # Refus
        self.vider()
        Client().poster("/demande", epc="1", nom="Bob", email="bob@exemple.com", motif="Voir")
        n = re.search(r'action="/admin/demande".*?name="id" value="(\d+)"', admin.lire("/admin")[2].decode())[1]
        admin.poster("/admin/demande", "/admin", id=n, choix="refuser")
        self.assertIn("ne peut pas donner suite", self.mails.read_text())
        self.assertNotIn("bob@exemple.com", admin.lire("/admin")[2].decode())

        # Mot de passe oublié : même réponse, courriel seulement au vrai compte
        avant = self.mails.read_text().count("Votre mot de passe")
        for m in ("inconnu@exemple.com", "admin@exemple.com", "awa@exemple.com"): self.assertEqual(Client().poster("/oubli", email=m)[1]["Location"], "/connexion")
        self.assertEqual(self.mails.read_text().count("Votre mot de passe"), avant + 1)

        # Suppression, puis limite d'essais de connexion
        admin.poster("/admin/compte", "/admin", id="2", choix="suspendre")
        admin.poster("/admin/compte", "/admin", id="2", choix="supprimer")
        self.assertNotIn("awa@exemple.com", admin.lire("/admin")[2].decode())
        self.vider()
        c = Client()
        r = [c.poster("/connexion", email="admin@exemple.com", mdp="faux")[2].decode() for _ in range(7)]
        self.assertIn("incorrect", r[5]); self.assertIn("Trop d’essais", r[6])
        journal = (self.d / "journal").read_text()
        self.assertNotRegex(journal, r"PHP (Warning|Fatal|Notice|Deprecated)")


if __name__ == "__main__": unittest.main()
