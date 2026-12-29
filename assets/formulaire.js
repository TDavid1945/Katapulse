// Formulaire de contact, commun aux pages FR (contact.html) et EN (en/index.html).
{
const ADRESSE='katservice@katapulse.com'; // adresse qui reçoit les demandes : la changer ici suffit pour l'envoi
const ENVOI='https://formsubmit.co/ajax/'+ADRESSE; // service d'envoi : la 1re demande reçue contient un lien d'activation à cliquer
const EN=document.documentElement.lang==='en';
const T=EN?{
 nom:'Name',entreprise:'Company',email:'Email',tel:'Phone',pays:'Country',activite:'Service',sep:': ',demande:'Request',bonjour:'Hello Katapulse,\n\n',
 copie:'Message copied',selection:'Selected: press Ctrl+C',requis:'Please fill in the required fields and tick the box.',encours:'Sending...',ok:'Thank you, your request has been sent. We will get back to you quickly.'
}:{
 nom:'Nom',entreprise:'Entreprise',email:'E-mail',tel:'Téléphone',pays:'Pays',activite:'Activité',sep:' : ',demande:'Demande',bonjour:'Bonjour Katapulse,\n\n',
 copie:'Message copié',selection:'Sélectionné : faites Ctrl+C',requis:'Merci de remplir les champs obligatoires et de cocher la case.',encours:'Envoi en cours...',ok:'Merci, votre demande est envoyée. Nous vous répondons rapidement.'
};
const $=id=>document.getElementById(id);
const fo=$('f'),etat=$('etat'),b=$('envoi'),sec=$('secours');
function texte(f){
 const l=(k,v)=>k+T.sep+(v||'-');
 return [l(T.nom,f.get('nom')),l(T.entreprise,f.get('entreprise')),l(T.email,f.get('email')),l(T.tel,f.get('telephone')),l(T.pays,f.get('pays')),l(T.activite,f.get('activite')),'',f.get('message')].join('\n');
}
function secours(f){
 const sujet=T.demande+' '+f.get('activite')+' - '+(f.get('entreprise')||f.get('nom')),t=texte(f);
 $('recap').value=t;
 $('parMail').href='mailto:'+ADRESSE+'?subject='+encodeURIComponent(sujet)+'&body='+encodeURIComponent(t);
 $('parWa').href='https://wa.me/14384599585?text='+encodeURIComponent(T.bonjour+t);
 sec.hidden=false;etat.className='etat';etat.textContent='';
}
$('copier').addEventListener('click',async e=>{
 const r=$('recap');
 try{await navigator.clipboard.writeText(r.value);e.target.textContent=T.copie;}
 catch(x){r.select();e.target.textContent=T.selection;}
});
fo.addEventListener('submit',async ev=>{
 ev.preventDefault();
 if(!fo.checkValidity()){fo.reportValidity();etat.className='etat ko';etat.textContent=T.requis;return;}
 const f=new FormData(fo);
 if(f.get('_honey'))return;
 sec.hidden=true;b.disabled=true;etat.className='etat';etat.textContent=T.encours;
 const corps={[T.nom]:f.get('nom'),[T.entreprise]:f.get('entreprise'),[T.email]:f.get('email'),[T.tel]:f.get('telephone'),[T.pays]:f.get('pays'),[T.activite]:f.get('activite'),'Message':f.get('message'),
  _subject:T.demande+' '+f.get('activite')+' - www.katapulse.com',_replyto:f.get('email'),_template:'table',_captcha:'false'};
 try{
  const r=await fetch(ENVOI,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify(corps)});
  const d=await r.json().catch(()=>({}));
  if(r.ok&&String(d.success)==='true'){fo.reset();etat.className='etat ok';etat.textContent=T.ok;}
  else throw new Error('refus');
 }catch(x){secours(f);}
 b.disabled=false;
});
}
