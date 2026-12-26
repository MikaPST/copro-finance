import {preferenceKey} from './preferences.js'
import {bannerArt} from './section-art.js'
import {$,api,button,canEdit,date,esc,icon,state as S,enabled} from './ui.js'
import {accountsAdmin,setupSessionSettings} from './accounts.js'
import {brandingCard} from './branding.js'
import {backupSettings,moduleSettings} from './admin-settings.js'
import {mcpAdmin} from './mcp-admin.js'
import {mcpReadAdmin} from './mcp-read.js'

const groups=[
 ['home','Résidence','Accès, outils et apparence','home'],
 ['years','Exercices','Publication et sauvegardes','year'],
 ['services','Services connectés','E-mails, IA et MCP','connections'],
 ['system','Maintenance','Mises à jour et historique','admin']
]
const normalize=text=>text.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase().replace(/[^a-z0-9]+/g,' ').trim()
const key=()=> preferenceKey(sessionStorage,'admin-section-'+S.data.user.id)
function exerciseCard(){
 const e=S.data.view?.exercise
 return `<article class="admin-exercise">
  <h2>Gestion de l’exercice</h2>
  <div class="admin-period">
   <span class="admin-icon">${icon('year')}</span>
   <div>${e?`<h3>Exercice ${esc(e.id)} <span class="admin-tag">${esc(e.state)}</span></h3>
   <p>Du ${date(e.start)} au ${date(e.end)}</p>`:`<h3>Aucun exercice</h3><p>Créez un exercice ou importez une sauvegarde ci-dessous.</p>`}</div>
   <div class="actions">${button('yearPage','Exercices et publication','year','button-confirm')}${e?.state==='Publié'?button('reopenAccess','Droits du conseil','lock'):''}${e?button('export','Exporter','export'):''}</div>
  </div>
 </article>`
}

function mailCard(){
 return `<article class="admin-mail">
  <div class="admin-flex">
   <span class="admin-icon">${icon('mail')}</span>
   <div><h2>Messagerie SMTP</h2>
   <p>Configurez les e-mails de rappel pour les administrateurs et le Conseil syndical.</p></div>
   <span class="admin-tag" data-admin-mail>Vérification…</span>
  </div>
  <div class="admin-line"><small>${enabled('notifications')?'Chaque membre choisit ses rappels dans les notifications.':'Les rappels sont suspendus. Réactivez les notifications dans Résidence → Fonctionnalités.'}</small>
   ${button('smtpSettings','Configurer le SMTP','admin')}</div>
 </article>`
}

function updatesCard(){
 return `<article class="release-card" data-releases>
  <div class="admin-flex">
   <span class="admin-icon">${icon('history')}</span>
   <div><h2>Mises à jour</h2><p>Versions stables du <a href="https://github.com/MikaPST/copro-finance/releases" target="_blank" rel="noopener noreferrer">dépôt GitHub de Copro Finance ↗</a></p></div>
   <button type="button" class="button-confirm" data-release-check>Vérifier maintenant</button>
  </div>
  <div data-release-info></div>
  <p role="status" data-release-notice></p>
 </article>`
}

function setupUpdates(root){
 const card=root.querySelector('[data-releases]'),info=card.querySelector('[data-release-info]')
 const notice=card.querySelector('[data-release-notice]'),check=card.querySelector('[data-release-check]')
 const project='https://github.com/MikaPST/copro-finance'
 const when=t=>new Date(t).toLocaleString('fr-FR',{dateStyle:'short',timeStyle:'short'})
 const last={installed:'Version installée',current:'Portail à jour',manual:'Intervention requise',failed:'Mise à jour interrompue, consultez le journal de la tâche'}
 let loaded=false,busy=false
 function render(d){
  const release=d.latest?`<a href="${project}/releases/tag/v${esc(d.latest)}" target="_blank" rel="noopener noreferrer">Version ${esc(d.latest)} ↗</a>`:'Non vérifiée'
  info.innerHTML=`<div class="admin-period">
    <div><h3>Version installée · ${esc(d.current)}</h3><p>${d.docker?'Image Docker':'Installation classique'}</p></div>
    <div><h3>${release}</h3><p>${d.checked?'Vérifiée le '+esc(when(d.checked)):'Lancez une première vérification.'}</p></div>
    ${d.latest?`<span class="admin-tag">${d.available?'Mise à jour disponible':d.latest===d.current?'À jour':'Version locale plus récente'}</span>`:''}
   </div>
   ${d.docker?`<div class="admin-line"><p>Les mises à jour se font sur l’hôte Docker. Les volumes et la configuration sont conservés.</p>
    <a href="${project}/blob/main/docs/docker.md" target="_blank" rel="noopener noreferrer">Mettre à jour l’image ↗</a></div>`:`
    <details class="release-guide" ${d.available?'open':''}>
     <summary>Préparer la mise à jour</summary>
     <p>Consultez les notes de version et conservez une sauvegarde privée. Dans le terminal de l’hébergeur, placez-vous dans le dossier public du portail, à côté de son fichier <b>index.php</b>.</p>
     <code data-release-command>(p=$(realpath ./index.php) &amp;&amp; cd "$(dirname "$p")/.." &amp;&amp; php bin/update.php --apply)</code>
     <button type="button" data-release-copy>${icon('document')} Copier la commande</button>
     <p>La commande Linux vérifie la dernière version stable sur GitHub et ses empreintes, puis installe la mise à jour si les fichiers et la base sont compatibles. Actualisez le portail pour vérifier la version.</p>
     <a href="${project}/blob/main/docs/wiki/maintenance.md" target="_blank" rel="noopener noreferrer">Mise à jour manuelle et dépannage ↗</a>
    </details>
    <div class="admin-line">
     <label><input type="checkbox" data-release-auto ${d.automatic?'checked':''}> Installer automatiquement les correctifs de la série ${esc(d.current.split('.').slice(0,2).join('.'))}.x</label>
     <span class="admin-tag">${d.automatic?(d.lastRun?'Autorisé':'Tâche à configurer'):'Désactivé'}</span>
    </div>
    <p>${d.available&&!d.compatible?'Cette nouvelle série demande une intervention manuelle. ':''}Une sauvegarde précède chaque installation. Les changements de base de données restent manuels.</p>
    ${d.lastRun?`<p>Dernière exécution le ${esc(when(d.lastRun))} · ${esc(last[d.result]||'À vérifier')}</p>`:''}
    <details ${d.automatic&&!d.lastRun?'open':''}><summary>Programmer la tâche chez mon hébergeur</summary>
    <p>Ajoutez cette commande aux tâches planifiées une fois par jour, en remplaçant le chemin par celui du portail. La case seule ne lance aucune installation.</p>
    <code>php /chemin/vers/copro-finance/bin/update.php --scheduled</code>
    <a href="${project}/blob/main/docs/wiki/maintenance.md" target="_blank" rel="noopener noreferrer">Guide de mise à jour ↗</a>
    </details>`}
   ${S.data.authMode==='wordpress_oidc'?`<div class="admin-line"><p><b>Copro Finance Connect</b> · Dès la version 1.3.0, activez les mises à jour automatiques dans WordPress → Extensions installées. Pour une version antérieure, remplacez le ZIP une première fois sans désactiver l’extension.</p></div>`:''}`
  const copy=info.querySelector('[data-release-copy]')
  if(copy)copy.onclick=async()=>{
   const command=info.querySelector('[data-release-command]')
   try{
    await navigator.clipboard.writeText(command.textContent)
    notice.textContent='Commande copiée. Collez-la dans le terminal de votre hébergement.'
   }catch{
    const range=document.createRange()
    range.selectNodeContents(command)
    const selection=window.getSelection()
    selection.removeAllRanges()
    selection.addRange(range)
    notice.textContent='Commande sélectionnée. Utilisez la fonction Copier de votre appareil.'
   }
  }
  const toggle=info.querySelector('[data-release-auto]')
  if(toggle)toggle.onchange=()=>request('updatesMode',{automatic:toggle.checked})
 }
 async function request(action,payload=null){
  if(busy)return
  busy=true
  const toggle=info.querySelector('[data-release-auto]')
  if(toggle)toggle.disabled=true
  check.disabled=true
  notice.textContent=action==='updatesCheck'?'Vérification sur GitHub…':''
  try{
   const data=await api(action,payload)
   render(data)
   notice.textContent=action==='updatesMode'?(data.automatic?'Autorisation enregistrée. Vérifiez la tâche planifiée chez votre hébergeur.':'Installation automatique désactivée.'):action==='updatesCheck'?'Vérification terminée.':''
  }catch(e){
   if(toggle&&action==='updatesMode')toggle.checked=!payload.automatic
   notice.textContent=e.message
  }finally{busy=false;check.disabled=false;if(toggle)toggle.disabled=false}
 }
 check.onclick=()=>request('updatesCheck',{})
 return ()=>{if(!loaded){loaded=true;request('updates')}}
}

function diagnosticsCard(){
 return `<article>
  <div class="admin-flex"><span class="admin-icon">${icon('admin')}</span>
   <div><h2>État technique</h2><p>Versions et sauvegarde de maintenance du serveur.</p></div>
   ${button('technical','État technique et imports','review')}
  </div>
  <div role="status" data-admin-diagnostics><p>Lecture des informations…</p></div>
 </article>`
}

function correctionsCard(){
 const e=S.data.view?.exercise
 return `<article><div class="admin-flex">
   <span class="admin-icon">${icon('history')}</span>
   <div><h2>Historique et corrections</h2>
    <p>${e?`Exercice ${esc(e.id)} · ${esc(e.state)}`:'Ces outils seront disponibles dès la création d’un exercice.'}</p>
   </div></div>
  ${e?`<div class="admin-line"><p>Consultez les modifications et restaurez une version si nécessaire.</p>
   ${button('historyPage','Journal et restaurations','history')}</div>
   ${canEdit()?`<div class="admin-line"><p>Vérifiez les corrections proposées pour les réponses et notes du Conseil.</p>
    ${button('import:field','Corriger depuis un fichier JSON','document')}</div>`:''}`:
   `<div class="admin-line">${button('yearPage','Exercices et publication','year')}</div>`}
 </article>`
}

function setup(){
 const root=$('[data-admin-page]')
 if(!root)return
 setupSessionSettings(root)
 const loadUpdates=setupUpdates(root)
 const controls=[...root.querySelectorAll('[data-admin-section]')]
 const search=root.querySelector('input[type=search]'),clear=root.querySelector('[data-admin-clear]')
 const matches=root.querySelector('[data-admin-matches]'),empty=root.querySelector('[data-admin-empty]')
 const cards=[...root.querySelectorAll('[data-admin-item]')].map(node=>{
  // Indexer les libellés, jamais les réponses de l’API ni les saisies des formulaires.
  const text=[...node.querySelectorAll('h2,h3,b,button,summary')].map(el=>el.textContent).join(' ')
  return {node,section:node.dataset.adminItem,index:normalize(node.dataset.keywords+' '+text)}
 })
 let section=sessionStorage.getItem(key())
 if(!groups.some(([id])=>id===section))section='home'
 let diagnostics=null,mailSaved=false
 const mail=root.querySelector('[data-admin-mail]')
 const mailState=active=>{
  mail.textContent=active?'Activée':'Désactivée'
  mail.classList.toggle('is-on',active)
 }
 root.addEventListener('smtp-saved',e=>{mailSaved=true;mailState(e.detail)})
 const loadInfo=()=>{
  if(diagnostics)return
  const area=root.querySelector('[data-admin-diagnostics]')
  diagnostics=api('technical').then(t=>{
   if(!root.isConnected)return
   if(!mailSaved)mailState(t.mail)
   const values=[[document.documentElement.dataset.appName,t.release],['PHP',t.php],[t.driver,t.databaseVersion],['Imports actifs',t.imports.length]]
   area.innerHTML=`<dl class="admin-metrics">${values.map(([k,v])=>`<div><dt>${esc(k)}</dt><dd>${esc(v)}</dd></div>`).join('')}</dl>
    <small>${t.backup?'Dernière sauvegarde de maintenance le '+date(t.backup):'Aucune sauvegarde de maintenance enregistrée.'} Les sauvegardes téléchargées manuellement sont indépendantes.</small>`
  }).catch(()=>{
   if(!mailSaved)mail.textContent='État indisponible'
   area.textContent='Informations techniques indisponibles. Rouvrez la rubrique pour réessayer.'
   diagnostics=null
  })
 }
 function show(){
  const query=normalize(search.value)
  const words=query.split(' ')
  clear.hidden=!search.value
  let count=0
  for(const control of controls)control.setAttribute('aria-pressed',String(!query&&section===control.dataset.adminSection))
  for(const {node,index,section:id} of cards){
   node.hidden=query?!words.every(word=>index.includes(word)):id!==section
   if(!node.hidden){
    count++
    if(id==='system'||id==='services')loadInfo()
    if(node.querySelector('[data-releases]'))loadUpdates()
   }
  }
  matches.hidden=!query||!count
  matches.textContent=query?`${count} rubrique${count>1?'s':''} trouvée${count>1?'s':''} dans l’administration`:''
  empty.hidden=!!count
 }
 function choose(id){
  section=id
  sessionStorage.setItem(key(),section)
  search.value=''
  show()
  if(root.getBoundingClientRect().top<0)window.scrollTo(0,0)
 }
 for(const control of controls)control.onclick=()=>choose(control.dataset.adminSection)
 const reset=()=>{search.value='';show();search.focus()}
 search.oninput=show
 search.onkeydown=e=>{if(e.key==='Escape')reset()}
 clear.onclick=reset
 empty.querySelector('button').onclick=reset
 root.querySelector('[data-admin-pending]').onclick=()=>{
  choose('home')
  root.querySelector('[data-modules] [type=submit]').focus()
 }
 show()
}

export function adminPage(){
 if(!S.data.user?.admin)return ''
 const entries=[
  ['home','utilisateurs comptes connexion accès droits rôles profils membres identifiants mot de passe wordpress locaux local administrateur conseil copropriétaire syndic installation déconnexion session expiration délai inactivité durée minutes heures'+(S.data.authMode==='wordpress_oidc'?' version extension connecteur mise à jour manuelle plugin zip':''),accountsAdmin()],
  ['home','fonctionnalités modules options activer désactiver outils masquer kanban réunion assemblée générale syndic budget documents comparatifs économies patrimoine analyses questions suggestions revue des comptes actions contrats mandats travaux devis chantiers notifications rappels',moduleSettings()],
  ['home','marque blanche identité apparence charte graphique thème couleurs logo personnalisation résidence nom portail',brandingCard()],
  ['years','exercice publier publication archiver brouillon repasser droits du conseil autorisation dates export exporter créer',exerciseCard()],
  ['years','sauvegardes exercices télécharger chiffrée importer archive restaurer récupération pdf mot de passe backup',backupSettings()],
  ['services','messagerie envoi courriels e-mails emails smtp serveur rappels notifications',mailCard()],
  ['services','intelligence artificielle ia mcp codex claude assistant accès lecture seule jeton révoquer connecter autoriser conseil délégation pdf kpi alertes diagnostic propositions écriture brouillon dépenses budgets actions questions contrats travaux économies',mcpReadAdmin()],
  ['services','intelligence artificielle ia mcp connecteur analyses suggestions reclassement destination service paramètres',mcpAdmin()],
  ['system','mise à jour mises à jour automatique versions github docker wordpress correctifs tâche cron',updatesCard()],
  ['system','technique état serveur sqlite mariadb base données php versions diagnostic imports',diagnosticsCard()],
  ['system','historique journal audit restaurations annuler corrections json',correctionsCard()]
 ]
 queueMicrotask(setup)
 return `<div class="admin-space" data-admin-page>
  <div class="admin-banner illustrated-band">
   <div><div class="eyebrow">${esc(document.documentElement.dataset.residence)}</div><h1>Administration</h1></div>
   <div class="admin-search">${icon('search')}<input type="search" aria-label="Rechercher un réglage" placeholder="Rechercher un réglage…" autocomplete="off" spellcheck="false">
    <button type="button" aria-label="Effacer la recherche" data-admin-clear hidden>${icon('close')}</button>
   </div>
   ${bannerArt('admin')}
  </div>
  <div class="admin-rail" role="group" aria-label="Rubriques de l’administration">
   ${groups.map(([id,name,detail,symbol])=>`<button type="button" data-admin-section="${id}" aria-controls="admin-results">
    <span>${icon(symbol)}</span><strong>${name}</strong><small>${detail}</small>
   </button>`).join('')}
  </div>
  <button type="button" data-admin-pending hidden>${icon('flag')} Fonctionnalités modifiées · Revoir les changements ${icon('arrow')}</button>
  <div id="admin-results">
   <p role="status" data-admin-matches hidden></p>
   ${entries.map(([section,keywords,body])=>`<div data-admin-item="${section}" data-keywords="${esc(keywords)}">${body}</div>`).join('')}
   <article class="admin-empty" data-admin-empty hidden><h2>Aucun réglage trouvé</h2><p>Essayez « sauvegarde », « utilisateur » ou « Codex ».</p>
    <button type="button">Effacer le filtre</button></article>
  </div>
  <div class="admin-project">
   <span>Version ${esc(document.querySelector('meta[name="copro-finance-version"]').content)}</span>
   <a href="https://github.com/MikaPST/copro-finance" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer"
      aria-label="Copro Finance sur GitHub (nouvel onglet)">Copro Finance sur GitHub <span aria-hidden="true">↗</span></a>
  </div>
 </div>`
}
