/* Habillage de fêtes : visible du 1er décembre au 6 janvier, puis retiré tout seul. Dessins Katapulse. */
(function(){
var d=new Date(),m=d.getMonth(),j=d.getDate();
if(!(window.KAT_SAISON===true||m===11||(m===0&&j<=6)))return;
var en=(document.documentElement.lang||'').indexOf('en')===0,an=m===0?d.getFullYear():d.getFullYear()+1;
function uri(s){return 'url("data:image/svg+xml,'+encodeURIComponent(s)+'")'}
function svg(w,h,b){return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '+w+' '+h+'" width="'+w+'" height="'+h+'">'+b+'</svg>'}
function boule(x,y,r,c){return '<circle cx="'+x+'" cy="'+y+'" r="'+r+'" fill="'+c+'"/><circle cx="'+(x-r*.35)+'" cy="'+(y-r*.35)+'" r="'+(r*.28)+'" fill="#fff" opacity=".75"/>'}
var sapins='';for(var x=4;x<160;x+=9)sapins+='<path d="M'+x+' 4l-7 8M'+x+' 4l6 9M'+x+' 5l-2 10M'+(x+4)+' 3l3 7" stroke="'+(x%2?'#1F7A4D':'#2E9460')+'" stroke-width="2.2" stroke-linecap="round" fill="none"/>';
var guirlande=svg(160,26,'<path d="M0 4Q40 9 80 4T160 4" stroke="#1F7A4D" stroke-width="5" fill="none"/>'+sapins+boule(26,17,5.5,'#FE6E15')+boule(66,14,4.5,'#023979')+boule(106,18,5.5,'#D62E3A')+boule(146,14,4.5,'#E8B23A'));
var etage=function(y,l,h){return '<path d="M100 '+y+'L'+(100+l)+' '+(y+h)+'Q100 '+(y+h-16)+' '+(100-l)+' '+(y+h)+'Z" fill="#1F7A4D"/><path d="M100 '+y+'L'+(100+l)+' '+(y+h)+'Q'+(100+l/2)+' '+(y+h-9)+' 100 '+(y+h-8)+'Z" fill="#2E9460"/>'};
var deco=[[86,82,6,'#FE6E15'],[116,96,5,'#E8B23A'],[78,128,6,'#D62E3A'],[110,136,7,'#fff'],[132,150,5,'#FE6E15'],[62,178,6,'#E8B23A'],[98,184,6,'#FE6E15'],[140,192,7,'#D62E3A'],[46,208,5,'#fff'],[118,214,5,'#E8B23A']].map(function(b,i){return '<g class="l'+(i%3)+'">'+boule(b[0],b[1],b[2],b[3])+'</g>'}).join('');
function cadeau(x,y,w,h,c,r){return '<rect x="'+x+'" y="'+y+'" width="'+w+'" height="'+h+'" rx="3" fill="'+c+'"/><rect x="'+(x+w/2-4)+'" y="'+y+'" width="8" height="'+h+'" fill="'+r+'"/><rect x="'+(x-2)+'" y="'+y+'" width="'+(w+4)+'" height="9" rx="2" fill="'+c+'"/><rect x="'+(x+w/2-4)+'" y="'+y+'" width="8" height="9" fill="'+r+'"/><path d="M'+(x+w/2)+' '+y+'c-6-14-22-9-12-1zM'+(x+w/2)+' '+y+'c6-14 22-9 12-1z" fill="'+r+'"/>'}
var sapin=svg(200,290,etage(36,48,72)+etage(72,66,82)+etage(116,82,108)+'<rect x="90" y="222" width="20" height="30" fill="#8A5A33"/><path d="M62 96Q100 118 134 90M52 162Q100 196 152 154M34 208Q100 244 170 204" stroke="#E8B23A" stroke-width="2.5" fill="none"/>'+deco+'<path d="M100 8l8 18 20 2-15 13 5 20-18-10-18 10 5-20-15-13 20-2z" fill="#E8B23A"/>'+cadeau(30,246,44,36,'#FE6E15','#fff')+cadeau(122,252,52,30,'#fff','#D62E3A')+cadeau(82,258,32,24,'#D62E3A','#E8B23A'));
var cadeaux=svg(130,70,cadeau(6,30,40,36,'#023979','#FE6E15')+cadeau(52,18,34,48,'#FE6E15','#fff')+cadeau(92,40,32,26,'#D62E3A','#E8B23A'));
var bonnet=svg(60,50,'<path d="M8 38C10 16 26 4 40 6c10 2 12 12 14 22-6-8-10-9-13-8 4 6 5 12 5 18z" fill="#D62E3A"/><rect x="4" y="34" width="46" height="11" rx="5.5" fill="#fff" stroke="#d9dee8"/><circle cx="53" cy="30" r="6.5" fill="#fff" stroke="#d9dee8"/>');
var css='.kf{pointer-events:none;position:absolute;line-height:0}.kf svg{display:block;width:100%;height:auto}'
+'.kf-gui{left:0;right:0;top:0;height:20px;background:'+uri(guirlande)+' repeat-x left top/123px 20px;z-index:3}'
+'.kf-voeux{position:relative;background:#D62E3A;color:#fff;text-align:center;font:700 15px/1.35 Inter,Arial,sans-serif;padding:9px 16px;border-bottom:3px solid #E8B23A}.kf-voeux b{color:#FFE08A}'
+'header.entete .logo{position:relative}.kf-bonnet{width:30px;left:-9px;top:-9px;transform:rotate(-18deg);z-index:4}'
+'.kf-h1,.kf-h2{bottom:4px;display:none}.kf-h1{width:40px;left:18px}.kf-h2{width:96px;right:14px}'
+'.kf-arbre{left:1vw;bottom:8px;display:none;z-index:2;filter:drop-shadow(0 8px 14px rgba(0,0,0,.3))}'
+'.kf-kdo{left:3vw;top:24px;width:150px;display:none;z-index:2}'
+'.kf-neige{inset:0;overflow:hidden;z-index:4}.kf-neige i{position:absolute;top:-12px;border-radius:50%;background:#fff;animation:kfn linear infinite}'
+'@keyframes kfn{to{transform:translate3d(26px,820px,0)}}@keyframes kfl{50%{opacity:.35}}.kf .l0{animation:kfl 1.8s infinite}.kf .l1{animation:kfl 2.4s .5s infinite}.kf .l2{animation:kfl 3s 1s infinite}'
+'@media (prefers-reduced-motion:reduce){.kf-neige{display:none}.kf *{animation:none!important}}@media print{.kf,.kf-voeux{display:none!important}}@media(max-width:640px){.kf-voeux{font-size:13px}.kf-bonnet{width:25px;left:-7px;top:-7px}}';
function el(cls,parent,html){var e=document.createElement('div');e.className='kf '+cls;e.setAttribute('aria-hidden','true');if(html)e.innerHTML=html;parent.appendChild(e);return e}
function go(){
var h=document.querySelector('header.entete');if(!h||h.querySelector('.kf-gui'))return;
var st=document.createElement('style');st.id='kf-css';st.textContent=css;document.head.appendChild(st);
if(getComputedStyle(h).position==='static')h.style.position='relative';
el('kf-gui',h);
var lg=h.querySelector('.logo');if(lg)el('kf-bonnet',lg,bonnet);
var h1=el('kf-h1',h,sapin),h2=el('kf-h2',h,cadeaux);
var v=document.createElement('div');v.className='kf-voeux';v.innerHTML=en?'★ <b>Merry Christmas</b> and a happy new year '+an+' from the whole Katapulse team ★':'★ <b>Joyeux Noël</b> et bonne année '+an+' : toute l’équipe Katapulse vous souhaite de belles fêtes ★';h.parentNode.insertBefore(v,h.nextSibling);
var hero=document.querySelector('.hero'),arbre,kdo;
if(hero){var n=el('kf-neige',hero);for(var i=0;i<38;i++){var f=document.createElement('i'),s=3+(i*7)%5;f.style.cssText='left:'+((i*53)%100)+'%;width:'+s+'px;height:'+s+'px;opacity:'+(.35+(i%4)*.15)+';animation-duration:'+(9+(i*5)%11)+'s;animation-delay:-'+((i*3)%17)+'s';n.appendChild(f)}
arbre=el('kf-arbre',hero,sapin)}
var sec=document.querySelector('.kmfleet');if(sec){if(getComputedStyle(sec).position==='static')sec.style.position='relative';kdo=el('kf-kdo',sec,cadeaux.replace(/#023979/g,'#fff'))}
function place(){var w=document.querySelector('header .wrap'),marge=w?w.getBoundingClientRect().left:0;
h1.style.display=marge>=90?'block':'none';h2.style.display=marge>=124?'block':'none';
if(arbre){var t=hero.querySelector('h1'),libre=t?t.getBoundingClientRect().left-hero.getBoundingClientRect().left:marge,l=Math.min(250,libre-24);arbre.style.display=l>=110&&innerWidth>900?'block':'none';arbre.style.width=l+'px';var b=hero.querySelector('.hero-bande');arbre.style.bottom=((b?b.offsetHeight:0)+4)+'px'}
if(kdo)kdo.style.display=marge>=110?'block':'none'}
place();addEventListener('resize',place);addEventListener('load',place)}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',go);else go();
})();
