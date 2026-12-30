import {t as l10n, trHtml, locale} from './i18n.js'
import {preferenceKey} from './preferences.js'
import {bannerArt} from './section-art.js'
import {$,api,button,canEdit,date,esc,icon,state as S,enabled} from './ui.js'
import {accountsAdmin,setupSessionSettings} from './accounts.js'
import {brandingCard} from './branding.js'
import {languageCard,setupLanguage} from './language-settings.js'
import {backupSettings,moduleSettings} from './admin-settings.js'
import {mcpAdmin} from './mcp-admin.js'
import {mcpReadAdmin} from './mcp-read.js'

const groups=[
 ['home',l10n("Résidence"),l10n("Accès, outils et apparence"),'home'],
 ['years',l10n("Exercices"),l10n("Publication et sauvegardes"),'year'],
 ['services',l10n("Services connectés"),l10n("E-mails, IA et MCP"),'connections'],
 ['system',l10n("Maintenance"),l10n("Mises à jour et historique"),'admin']
]
const normalize=text=>text.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase().replace(/[^a-z0-9]+/g,' ').trim()
const key=()=> preferenceKey(sessionStorage,'admin-section-'+S.data.user.id)
function exerciseCard(){
 const e=S.data.view?.exercise
 return `<article class="admin-exercise">
  <h2>${trHtml("Gestion de l’exercice")}</h2>
  <div class="admin-period">
   <span class="admin-icon">${icon('year')}</span>
   <div>${e?`<h3>${trHtml("Exercice")} ${esc(e.id)} <span class="admin-tag">${trHtml(e.state)}</span></h3>
   <p>${trHtml("Du")} ${date(e.start)} ${trHtml("au")} ${date(e.end)}</p>`:`<h3>${trHtml("Aucun exercice")}</h3><p>${trHtml("Créez un exercice ou importez une sauvegarde ci-dessous.")}</p>`}</div>
   <div class="actions">${button('yearPage',l10n("Exercices et publication"),'year','button-confirm')}${e?.state==='Publié'?button('reopenAccess',l10n("Droits du conseil"),'lock'):''}${e?button('export',l10n("Exporter"),'export'):''}</div>
  </div>
 </article>`
}

function mailCard(){
 return `<article class="admin-mail">
  <div class="admin-flex">
   <span class="admin-icon">${icon('mail')}</span>
   <div><h2>${trHtml("Messagerie SMTP")}</h2>
   <p>${trHtml("Configurez les rappels du Conseil et les e-mails de maintenance des administrateurs.")}</p></div>
   <span class="admin-tag" data-admin-mail>${trHtml("Vérification…")}</span>
  </div>
  <div class="admin-line"><small>${enabled('notifications')?l10n("Chaque membre choisit ses rappels dans les notifications."):l10n("Les rappels sont suspendus. Réactivez les notifications dans Résidence → Fonctionnalités.")}</small>
   ${button('smtpSettings',l10n("Configurer le SMTP"),'admin')}</div>
 </article>`
}

let discovery
function releaseAlert(d){
 const rail=$('#rail'),current=rail?.querySelector('[data-release-alert]')
 if(!rail||!S.data.user.admin)return
 if(!d.available||!(d.classic||d.docker)||d.unavailable||!d.offer){current?.remove();return}
 if(current?.dataset.releaseAlert===d.latest)return
 current?.remove()
 const link=document.createElement('a')
 link.href='#admin'
 link.dataset.releaseAlert=d.latest
 link.title=(l10n("Mise à jour disponible ·")+" ")+d.latest
 link.setAttribute('aria-label',link.title)
 link.innerHTML=`${icon('refresh')}<span>${trHtml("Mise à jour ·")} ${esc(d.latest)}</span>`
 link.onclick=()=>{
  sessionStorage.setItem(key(),'system')
  document.body.classList.remove('open')
  if(S.page==='admin')$('[data-admin-section=system]')?.click()
 }
 rail.querySelector('#account').before(link)
}

// Le chargement du dossier ne dépend pas de la disponibilité de GitHub.
export function discoverUpdates(){
 if(S.data.user.admin&&location.hash==='#admin'&&new URLSearchParams(location.search).get('maintenance')==='updates'){
  sessionStorage.setItem(key(),'system')
 }
 discovery=api('updatesDiscover',{}).then(d=>{
  releaseAlert(d)
  return d
 }).catch(()=>null).finally(()=>{discovery=null})
}

function updatesCard(){
 const installed=document.querySelector('meta[name="copro-finance-version"]')?.content
 return `<article class="release-card" data-releases>
  <div class="admin-flex">
   <span class="admin-icon">${icon('history')}</span>
   <div><div class="release-heading"><h2>${trHtml("Mises à jour")}</h2>
    <span class="release-badge" data-release-status="checking" role="status" aria-atomic="true">${icon('clock')}${trHtml("Vérification…")}</span></div>
    <p>${trHtml("Versions stables du")} <a href="https://github.com/MikaPST/copro-finance/releases" target="_blank" rel="noopener noreferrer">${trHtml("dépôt GitHub de Copro Finance ↗")}</a></p></div>
   <div class="release-actions">
    <button type="button" class="button-confirm" data-release-check>${trHtml("Vérifier maintenant")}</button>
   </div>
  </div>
  <div data-release-info>${installed?`<div class="admin-period"><div><h3>${trHtml("Version installée ·")} ${esc(installed)}</h3></div></div>`:''}</div>
  <p role="status" data-release-notice></p>
 </article>`
}

function setupUpdates(root){
 const card=root.querySelector('[data-releases]'),info=card.querySelector('[data-release-info]')
 const notice=card.querySelector('[data-release-notice]'),check=card.querySelector('[data-release-check]')
 const badge=card.querySelector('[data-release-status]')
 const labels={
  checking:['clock',l10n("Vérification…")],current:['checked',l10n("À jour")],available:['refresh',l10n("Mise à jour disponible")],
  installing:['clock',l10n("Mise à jour en cours")],unknown:['flag',l10n("Version à vérifier")],
  unavailable:['flag',l10n("Vérification indisponible")],newer:['flag',l10n("Version locale plus récente")]
 }
 function showStatus(state){
  if(badge.dataset.releaseStatus===state)return
  const [symbol,label]=labels[state]
  badge.dataset.releaseStatus=state
  badge.innerHTML=icon(symbol)+esc(label)
 }
 function versionStatus(d){
  if(active)return 'installing'
  if(d.unavailable)return 'unavailable'
  // Le serveur ne fournit l’empreinte que pour une vérification encore valable.
  if(!d.latest||!d.checked||!d.offer)return 'unknown'
  if(d.available)return 'available'
  return d.latest===d.current?'current':'newer'
 }
 const project='https://github.com/MikaPST/copro-finance'
 const when=(t,timeStyle='short')=>new Date(t).toLocaleString(locale,{dateStyle:'short',timeStyle})
 const last={installed:l10n("Version installée"),current:l10n("Portail à jour"),manual:l10n("Intervention requise"),failed:l10n("Échec de la tentative"),interrupted:l10n("Installation interrompue")}
 const steps={
  queued:l10n("En attente du prochain passage de la tâche. Vous pouvez fermer cet onglet."),
  sourceReady:l10n("Version actuelle vérifiée."),
  packagesReady:l10n("Les deux archives sont prêtes."),
  checking:l10n("Téléchargement et vérification des fichiers du portail…"),
  backup:l10n("Création et vérification de la sauvegarde…"),
  replacing:l10n("Sauvegarde vérifiée. Installation de la nouvelle version…")
 }
 const webSteps={
  queued:l10n("Récupération de la version actuelle pour le retour arrière…"),
  sourceReady:l10n("Téléchargement et vérification de la nouvelle version…"),
  packagesReady:l10n("Les deux archives sont prêtes. Démarrage des contrôles…")
 }
 // Jalons réels. Seuls les téléchargements et la compression avancent entre deux jalons.
 const phases=[l10n("Préparer le retour arrière"),l10n("Télécharger la nouvelle version"),l10n("Contrôler la compatibilité"),l10n("Sauvegarder et vérifier les données"),l10n("Installer et contrôler le portail")]
 const milestones={
  queued:[0,0,20],sourceReady:[1,20,20],packagesReady:[2,40],
  workerChecking:[0,1],
  checking:[2,42,0,l10n("Contrôle des archives et de la compatibilité…")],
  preparing:[2,48,0,l10n("Vérification des fichiers du portail…")],
  backup:[3,55,0,l10n("Sauvegarde de la base de données…")],
  attachments:[3,62,0,l10n("Contrôle des justificatifs à sauvegarder…")],
  compressing:[3,68,10,l10n("Compression de la sauvegarde…")],
  verifyingBackup:[3,78,0,l10n("Vérification de la sauvegarde…")],
  replacing:[4,85,0,l10n("Installation des nouveaux fichiers…")],
  verifyingInstall:[4,95,0,l10n("Contrôle du portail installé…")],
  installed:[5,100]
 }
 const results={
  installed:l10n("Mise à jour terminée. Actualisez le portail pour charger les nouveaux fichiers."),
  cancelled:l10n("Demande annulée. Aucune modification du portail."),
  expired:l10n("Demande expirée. Lancez une nouvelle vérification sur GitHub."),
  storage:l10n("Préparation impossible. Vérifiez les droits et l’espace disponible dans le stockage privé."),
  interrupted:l10n("Installation interrompue. Vérifiez le portail et le journal de maintenance avant tout nouvel essai."),
  checkFailed:l10n("Vérification impossible. Contrôlez la connexion à GitHub, les droits et la version disponible."),
  changed:l10n("Le paquet a changé. Vérifiez à nouveau la version sur GitHub."),
  migration:l10n("Une migration de la base de données est nécessaire. Aucun fichier remplacé. Suivez le guide de mise à jour manuelle."),
  incompatible:l10n("Les prérequis de cette version ne sont pas remplis. Aucun fichier remplacé. Consultez le guide de mise à jour manuelle."),
  customized:l10n("Des fichiers sont personnalisés ou absents. Utilisez la mise à jour manuelle."),
  occupied:l10n("Le portail était occupé. Réessayez pendant une période plus calme."),
  backupFailed:l10n("Échec de la sauvegarde. Aucun fichier du portail remplacé. Vérifiez l’espace libre, les droits et les pièces."),
  installFailed:l10n("Installation interrompue. La version précédente est en place. Vérifiez le journal avant de réessayer.")
 }
 let loaded=false,busy=false,timer,deadline=0,active=false,paused=false,initialVersion
 const canAdvance=job=>job?.mode==='web'&&Object.hasOwn(webSteps,job.status)
 let clock,lastSignal,started,trackedJob
 function signal(phase,percent=0){
  if(!Object.hasOwn(milestones,phase))return
  const bar=info.querySelector('progress')
  if(!bar)return
  const [index,base,span=0,message]=milestones[phase]
  lastSignal=performance.now()
  info.querySelector('[data-release-wait]').hidden=true
  bar.value=Math.max(bar.value,base+Math.floor(span*Math.max(0,Math.min(100,percent))/100))
  info.querySelector('[data-release-percent]').textContent=bar.value+' %'
  const stage=info.querySelector('[data-release-stage]')
  if(message&&stage.textContent!==message)stage.textContent=message
  info.querySelectorAll('.release-phases li').forEach((el,i)=>{
   el.classList.toggle('is-done',i<index)
   if(i===index)el.setAttribute('aria-current','step')
   else el.removeAttribute('aria-current')
  })
 }
 function watch(job){
  clearInterval(clock)
  const bar=info.querySelector('progress')
  if(!bar)return
  if(trackedJob!==job.id){
   trackedJob=job.id
   started=performance.now()-Math.max(0,Date.now()-Date.parse(job.created))
  }
  // La tâche démarre avec « checking » avant de télécharger les deux archives.
  signal(job.mode==='worker'&&job.status==='checking'?'workerChecking':job.status)
  if(!active||paused)return
  const elapsed=info.querySelector('[data-release-elapsed]'),wait=info.querySelector('[data-release-wait]')
  const tick=()=>{
   if(!bar.isConnected){clearInterval(clock);return}
   const now=performance.now(),seconds=Math.floor((now-started)/1000),silence=Math.floor((now-lastSignal)/1000)
   elapsed.textContent=`${l10n("Temps écoulé ·")} ${Math.floor(seconds/60)} min ${String(seconds%60).padStart(2,'0')} s`
   wait.hidden=silence<30
  }
  tick()
  clock=setInterval(tick,1000)
 }
 function progress(d){
  const job=d.job
  if(!job)return ''
  const pending=paused||job.status==='queued'&&job.mode!=='web',success=job.status==='installed'
  const reload=success&&job.to===d.current&&initialVersion!==d.current
  const message=paused?l10n("Préparation en pause. Reprenez dans les 15 minutes suivant votre demande."):
   canAdvance(job)?webSteps[job.status]:success&&!reload?l10n("Mise à jour terminée."):
   steps[job.status]||results[job.status]||l10n("Vérifiez le journal de maintenance.")
  const track=active||reload,open=info.querySelector('.release-phases')?.open
  const warning=!active&&!success&&job.status!=='cancelled'
  return `<div class="release-result admin-flex ${warning?'is-warning':''}" data-release-result>
    <span class="admin-icon">${icon(success?'checked':active?'clock':'history')}</span>
    <div><div class="release-caption"><span><b>${esc(job.from)} → ${esc(job.to)}</b> · ${esc(when(job.created))}</span>
     ${track?'<strong data-release-percent></strong>':''}</div>
     ${track?`<progress max="100" value="0" aria-label="${trHtml("Progression estimée de la mise à jour")}"></progress>`:''}
     <p data-release-stage role="status">${esc(message)}</p>
     ${track?`<div class="release-detail">
      <details class="release-phases" ${open?'open':''}>
       <summary>${trHtml("Détail des étapes")}</summary>
       <ol>${phases.map(label=>`<li>${esc(label)}</li>`).join('')}</ol>
      </details>
      <span aria-live="off" data-release-elapsed></span>
     </div><small hidden role="status" data-release-wait>${trHtml("Aucun nouveau signal depuis au moins 30 secondes. Le serveur peut encore travailler. Gardez cet onglet ouvert sans relancer l’installation.")}</small>`:''}
     ${canAdvance(job)&&!paused?`<small>${trHtml("Gardez cet onglet ouvert jusqu’à la fin.")}</small>`:''}
     ${job.backup?`<small>${trHtml("Sauvegarde privée vérifiée ·")} <code>${esc(job.backup)}</code></small>`:''}
    </div>
    ${pending?`<button type="button" data-release-cancel>${trHtml("Annuler la demande")}</button>`:''}
    ${paused?`<button type="button" class="button-confirm" data-release-resume>${trHtml("Reprendre la mise à jour")}</button>`:''}
    ${reload?`<button type="button" data-release-reload>${icon('refresh')} ${trHtml("Actualiser le portail")}</button>`:''}
   </div>`
 }
 function releaseMail(d){
  if(!(d.classic||d.docker)||!d.mail)return ''
  const mail=d.mail
  const note=mail.ready==='off'?l10n("Envoi en pause. Activez le SMTP dans Services connectés."):
   mail.ready==='missing'?l10n("Envoi indisponible. Vérifiez la configuration de PHPMailer sur le serveur."):
   l10n("Un message individuel par administrateur actif, une seule fois par version pour chaque événement.")
  const option=(type,label,help)=>{
   // Le serveur conserve le dernier essai de chaque type pour éviter les doubles envois.
   const target=type==='installed'?d.current:d.available&&d.latest
   const last=mail.notices?.[type]
   const state=target&&last?.version===target?last:null
   const detail={failed:l10n("Échec de l’envoi"),partial:l10n("Envoi partiel"),sent:l10n("Envoyé"),sending:l10n("Envoi non confirmé")}[state?.status]
   const test=detail&&state.status!=='sent'&&mail.ready==='ready'
   return `<label><input type="checkbox" data-release-mail="${type}" ${mail[type]?'checked':''}>
    <span><b>${label}</b><small>${help}</small>
     ${detail?`<small class="${state.status==='sent'?'':'warn'}">${detail} · ${esc(state.version)}</small>`:''}
     ${test?`<small>${trHtml("Testez l’envoi dans Services connectés → Messagerie SMTP.")}</small>`:''}</span></label>`
  }
  return `<fieldset class="release-mail">
   <legend>${trHtml("Notifications par e-mail")}</legend>
   <p>${note}</p>
   <div>${option('available',l10n("Nouvelle version disponible"),d.automatic?l10n("Les nouvelles séries sont annoncées. Les correctifs automatiques ne déclenchent pas cette alerte."):l10n("À la détection d’une nouvelle version stable."))}
   ${d.docker?'':option('installed',l10n("Mise à jour réussie"),l10n("Après chaque installation, même automatique."))}</div>
  </fieldset>`
 }
 function docker(d){
  const ready=versionStatus(d)==='available'
  return `<p class="release-frequency">${trHtml("Vérification automatique à la première visite toutes les 24 h. Vous pouvez vérifier à tout moment.")}</p>
   <div class="release-guide docker-release">
    ${ready?`<h3>${trHtml("Image Docker {version} disponible").replace("{version}",esc(d.latest))}</h3>
     <p>${trHtml("Sauvegardez vos données. Après le téléchargement, recréez le conteneur avec les mêmes volumes et réglages.")}</p>
     <code data-release-command>docker pull ghcr.io/mikapst/copro-finance:latest</code>
     <button type="button" data-release-copy>${icon('document')} ${trHtml("Copier la commande")}</button>`:
      `<p>${trHtml("Les mises à jour de l’image se font sur l’hôte Docker.")}</p>`}
    <a href="${project}/blob/main/docs/docker.md#mise-à-jour-de-limage" target="_blank" rel="noopener noreferrer">${trHtml("Guide de mise à jour Docker ↗")}</a>
   </div>${releaseMail(d)}`
 }
 const series=d=>d.manualCompatible&&!d.compatible
 const manual=d=>!d.classic||(!d.compatible&&!d.manualCompatible)||
  (d.job?.to===d.latest&&['migration','incompatible','customized'].includes(d.job?.status))
 function installAction(d){
  card.querySelector('[data-release-install]')?.remove()
  const ready=d&&versionStatus(d)==='available'&&!d.docker&&!manual(d)&&(d.workerReady||!d.webIssue)
  check.classList.toggle('button-confirm',!ready)
  if(!ready)return
  const install=document.createElement('button')
  install.type='button'
  install.className='button-confirm'
  install.dataset.releaseInstall=''
  install.setAttribute('aria-describedby','release-install-note')
  install.innerHTML=`${icon('refresh')} ${trHtml("Mettre à jour vers")} ${esc(d.latest)}`
  install.onclick=()=>series(d)?confirmSeries(d,install):request('updatesInstall',{version:d.latest,offer:d.offer})
  check.before(install)
 }
 function classic(d){
  const available=d.available&&!active
  const command=d.workerCommand||'php /chemin/vers/copro-finance/bin/update.php --worker'
  const previous=available&&d.job?.status==='installed'&&d.job.to===d.current&&initialVersion===d.current
  return `
   ${d.unavailable?`<p class="warn">${trHtml("GitHub est momentanément inaccessible. Utilisez « Vérifier maintenant » pour réessayer.")}</p>`:''}
   ${available&&!d.unavailable&&!manual(d)?`<p class="release-click" id="release-install-note">${
    !d.offer||!d.checked?l10n("Utilisez « Vérifier maintenant » pour actualiser la version proposée."):
    !d.workerReady&&d.webIssue?esc(d.webIssue)+(" "+l10n("Utilisez la commande de secours ou le traitement en arrière-plan.")):
    (series(d)?`<b>${trHtml("Changement de série à confirmer.")}</b> `:'')+
    (l10n("Les exercices et les pièces seront sauvegardés et vérifiés avant l’installation.")+" ")+
    (d.workerReady?l10n("Vous pourrez fermer cet onglet après le lancement."):l10n("Gardez cet onglet ouvert jusqu’à la fin."))
   }</p>`:''}
   ${available&&manual(d)?`<p>${trHtml("Cette version demande une")} <a href="${project}/blob/main/docs/wiki/maintenance.md" target="_blank" rel="noopener noreferrer">${trHtml("mise à jour manuelle ↗")}</a>.</p>`:''}
   ${previous?`<details class="release-previous"><summary>${trHtml("Dernière installation réussie ·")} ${esc(d.job.from)} → ${esc(d.job.to)}</summary>${progress(d)}</details>`:progress(d)}
   ${d.classic?`<p class="release-frequency">${trHtml("Recherche automatique toutes les 24 h à la première visite d’un membre connecté. Vérification manuelle à tout moment.")}</p>`:''}
   ${d.classic?`<details class="release-worker">
    <summary>${trHtml("Traitement en arrière-plan · facultatif")}</summary>
    <p>${trHtml("Cette tâche permet de fermer l’onglet dès le lancement de la mise à jour. La recherche de versions fonctionne indépendamment.")}</p>
    <p>${trHtml("Dans les tâches planifiées de votre hébergement, programmez cette commande")} <b>${trHtml("toutes les minutes")}</b> ${trHtml("avec le compte du portail et PHP 8.5.")}${d.workerCommand?'':(" "+l10n("Remplacez le chemin par celui du dossier privé."))}</p>
    <code data-worker-command>${esc(command)}</code>
    <div class="actions">
     <button type="button" data-worker-copy>${icon('document')} ${trHtml("Copier la commande")}</button>
     <button type="button" data-worker-refresh>${icon('refresh')} ${trHtml("Vérifier la tâche")}</button>
    </div>
    <p>${trHtml("Sans demande, la tâche ne télécharge rien.")}${d.heartbeat?(" "+l10n("Dernier passage le")+" ")+esc(when(d.heartbeat))+'.':''}</p>
   </details>`:''}
   <details class="release-guide">
    <summary>${trHtml("Commande de secours et mise à jour manuelle")}</summary>
    <p>${trHtml("Pour une installation Linux depuis le README, ouvrez le terminal dans le dossier public, à côté de")} <b>index.php</b>${trHtml(". Cette commande installe la dernière version stable compatible avec la base, après sauvegarde.")}</p>
    <code data-release-command>(p=$(realpath ./index.php) &amp;&amp; cd "$(dirname "$p")/.." &amp;&amp; php bin/update.php --apply)</code>
    <button type="button" data-release-copy>${icon('document')} ${trHtml("Copier la commande")}</button>
    <p>${trHtml("En cas de migration, conservez une copie complète de votre hébergement et suivez le guide.")}</p>
    <a href="${project}/blob/main/docs/wiki/maintenance.md" target="_blank" rel="noopener noreferrer">${trHtml("Mise à jour manuelle et dépannage ↗")}</a>
   </details>
   <div class="admin-line">
    <label><input type="checkbox" data-release-auto ${d.automatic?'checked':''}> ${trHtml("Installer automatiquement les correctifs de la série")} ${esc(d.current.split('.').slice(0,2).join('.'))}.x</label>
    <span class="admin-tag">${d.automatic?l10n("Autorisé"):l10n("Désactivé")}</span>
   </div>
   <details class="release-daily" ${d.automatic?'open':''}><summary>${trHtml("Programmer les mises à jour automatiques")}</summary>
    <p>${trHtml("Pour installer les correctifs sans intervention, cochez la case et ajoutez cette commande une fois par jour en adaptant le chemin. Chaque installation commence par une sauvegarde.")}</p>
    <code>php /chemin/vers/copro-finance/bin/update.php --scheduled</code>
   </details>
   ${releaseMail(d)}
   ${d.lastRun?`<p>${trHtml("Dernière exécution le")} ${esc(when(d.lastRun))} · ${esc(last[d.result]||l10n("À vérifier"))}</p>`:''}`
 }
 function confirmSeries(d,install){
  const line=info.querySelector('.release-click')
  const panel=document.createElement('section')
  panel.className='release-result is-warning'
  panel.setAttribute('aria-labelledby','release-series-title')
  panel.innerHTML=`<h3 id="release-series-title" tabindex="-1">${trHtml("Passer de la version")} ${esc(d.current)} ${trHtml("à la version")} ${esc(d.latest)} ?</h3>
   <p>${trHtml("Avant toute modification, Copro Finance contrôle les fichiers et les prérequis. Si une migration est nécessaire ou si un prérequis manque, l’installation s’arrête.")}</p>
   <p id="release-series-scope">${trHtml("Une sauvegarde automatique sera créée et vérifiée avant le remplacement des fichiers. Votre accord vaut uniquement pour cette mise à jour.")}</p>
   <div class="actions">
    <button type="button" data-release-dismiss>${trHtml("Annuler")}</button>
    <button type="button" class="button-confirm" data-release-confirm aria-describedby="release-series-scope">${trHtml("Confirmer l’installation de")} ${esc(d.latest)}</button>
   </div>`
  const dismiss=()=>{
   if(busy)return
   panel.replaceWith(line)
   check.before(install)
   install.focus()
  }
  panel.querySelector('[data-release-dismiss]').onclick=dismiss
  panel.onkeydown=e=>{if(e.key==='Escape'){e.preventDefault();dismiss()}}
  panel.querySelector('[data-release-confirm]').onclick=()=>{
   if(busy||!panel.isConnected)return
   panel.replaceWith(line)
   request('updatesInstall',{version:d.latest,offer:d.offer,from:d.current,confirmSeries:true})
  }
  install.remove()
  line.replaceWith(panel)
  panel.querySelector('h3').focus()
 }
 function render(d,advancing=false){
  initialVersion??=d.current
  active=Object.hasOwn(steps,d.job?.status)
  paused=canAdvance(d.job)&&!advancing
  showStatus(versionStatus(d))
  releaseAlert(d)
  const release=d.latest?`<a href="${project}/releases/tag/v${esc(d.latest)}" target="_blank" rel="noopener noreferrer">${trHtml("Version")} ${esc(d.latest)} ↗</a>`:l10n("Non vérifiée")
  info.innerHTML=`<div class="admin-period">
    <div><h3>${trHtml("Version installée ·")} ${esc(d.current)}</h3><p>${d.docker?l10n("Image Docker"):l10n("Installation classique")}</p></div>
    <div><h3>${release}</h3><p>${d.checked?(l10n("Vérifiée le")+" ")+esc(when(d.checked,'medium')):l10n("Aucune vérification récente.")}</p></div>
   </div>
   ${d.docker?docker(d):classic(d)}
   ${S.data.authMode==='wordpress_oidc'?`<div class="admin-line"><p><b>Copro Finance Connect</b> ${trHtml("· Dès la version 1.3.0, activez les mises à jour automatiques dans WordPress → Extensions installées. Pour une version antérieure, remplacez le ZIP une première fois sans désactiver l’extension.")}</p></div>`:''}`
  installAction(d)
  watch(d.job)
  const bind=(attr,fn)=>info.querySelector('['+attr+']')?.addEventListener('click',fn)
  for(const key of ['release','worker'])bind('data-'+key+'-copy',async()=>{
   const command=info.querySelector('[data-'+key+'-command]')
   try{
    await navigator.clipboard.writeText(command.textContent)
    notice.textContent=key==='worker'?l10n("Commande copiée. Ajoutez-la aux tâches planifiées de votre hébergement."):l10n("Commande copiée. Collez-la dans le terminal de votre hébergement.")
   }catch{
    const range=document.createRange()
    range.selectNodeContents(command)
    const selection=window.getSelection()
    selection.removeAllRanges()
    selection.addRange(range)
    notice.textContent=l10n("Commande sélectionnée. Utilisez la fonction Copier de votre appareil.")
   }
  })
  bind('data-worker-refresh',()=>request('updates',null,'worker'))
  bind('data-release-resume',()=>{
   if(busy)return
   render(d,true)
   request('updatesStep',{id:d.job.id,step:d.job.status})
  })
  bind('data-release-cancel',()=>request('updatesCancel',{id:d.job.id}))
  bind('data-release-reload',()=>location.reload())
  const toggle=info.querySelector('[data-release-auto]')
  if(toggle)toggle.onchange=()=>request('updatesMode',{automatic:toggle.checked})
  const mail=[...info.querySelectorAll('[data-release-mail]')]
  for(const field of mail)field.onchange=()=>request('updatesMail',Object.fromEntries(mail.map(f=>[f.dataset.releaseMail,f.checked])))
  if(active)info.querySelectorAll('input').forEach(el=>el.disabled=true)
 }
 function follow(delay){
  clearTimeout(timer)
  if(!active||paused){deadline=0;return}
  if(!deadline)deadline=Date.now()+20*60*1000
  if(Date.now()>deadline){
   notice.textContent=l10n("Le suivi est en pause. Actualisez le portail pour vérifier le résultat.")
   return
  }
  timer=setTimeout(()=>{
   if(!card.isConnected||card.closest('[hidden]')){loaded=false;return}
   if(document.hidden){follow(10000);return}
   request('updates',null,'follow')
  },delay)
 }
 async function request(action,payload=null,reason=''){
  if(busy)return
  busy=true
  clearTimeout(timer)
  const toggle=info.querySelector('[data-release-auto]')
  const buttons=card.querySelectorAll('button,input')
  buttons.forEach(el=>el.disabled=true)
  if(reason!=='follow')notice.textContent=action==='updatesCheck'?l10n("Vérification sur GitHub…"):''
  let delay=5000,readTimeout
  const reading=action==='updatesCheck'||(action==='updates'&&reason!=='follow')
  if(reading){
   showStatus('checking')
   check.textContent=action==='updatesCheck'?l10n("Vérification en cours…"):l10n("Lecture du statut…")
  }
  try{
   // Limiter seulement l’attente de lecture, sans interrompre une installation ni la rejouer.
   const read=async()=>{
    // Seule la lecture du statut peut partager la recherche automatique de connexion.
    const discovered=action==='updates'&&discovery?await discovery:null
    return discovered??api(action,payload)
   }
   const step=body=>api('updatesStep',body,null,{},signal)
   let data=reading?await Promise.race([read(),new Promise((_,reject)=>{
    readTimeout=setTimeout(()=>reject(new Error(l10n("La vérification prend trop de temps. Réessayez avec « Vérifier maintenant »."))),30000)
   })]):action==='updatesStep'?await step(payload):await api(action,payload)
   if(action==='updatesInstall'||action==='updatesStep'){
    const id=data.job?.id
    // Une étape validée par réponse. Sur perte de connexion, le suivi relit uniquement l’état.
    for(let i=0;i<3&&canAdvance(data.job)&&data.job.id===id;i++){
     render(data,true)
     data=await step({id,step:data.job.status})
    }
   }
   render(data)
   notice.textContent=action==='updatesMode'?(data.automatic?l10n("Autorisation enregistrée. Vérifiez la tâche planifiée chez votre hébergeur."):l10n("Installation automatique désactivée.")):
    reason==='worker'?(data.workerReady?l10n("Traitement en arrière-plan actif."):l10n("Tâche non détectée. Vérifiez la commande et attendez son premier passage.")):
    action==='updatesMail'?l10n("Préférences de notification enregistrées."):
    action==='updatesCheck'?l10n("Vérification terminée."):''
  }catch(e){
   if(reading||e.maintenance){
    showStatus(e.maintenance?'installing':'unavailable')
    installAction(null)
    info.querySelector('[data-release-confirm]')?.closest('section')?.remove()
    info.querySelector('.release-click')?.remove()
   }
   if(toggle&&action==='updatesMode')toggle.checked=!payload.automatic
   if(action==='updatesMail')info.querySelectorAll('[data-release-mail]').forEach(el=>el.checked=el.defaultChecked)
   if(e.maintenance){
    active=true
    paused=false
    delay=15000
    notice.textContent=l10n("Portail en maintenance. Le suivi reprendra automatiquement après la sauvegarde et l’installation.")
   }else if(['updatesInstall','updatesStep','updatesCancel'].includes(action)||reason==='follow'){
    paused=false
    active=![401,403].includes(e.status)
    notice.textContent=e.status?e.message:l10n("Connexion interrompue. Vérification de l’état en cours…")
   }else notice.textContent=e.message
  }finally{
   clearTimeout(readTimeout)
   busy=false
   buttons.forEach(el=>el.disabled=false)
   check.textContent=l10n("Vérifier maintenant")
   check.disabled=active
   const install=card.querySelector('[data-release-install]')
   if(install)install.disabled=active
   follow(delay)
  }
 }
 check.onclick=()=>request('updatesCheck',{})
 root.addEventListener('smtp-saved',()=>{
  if(loaded&&!active&&!busy)request('updates')
 })
 return visible=>{
  if(!visible){loaded=false;return}
  if(loaded)return
  loaded=true
  request('updates')
 }
}

function diagnosticsCard(){
 return `<article>
  <div class="admin-flex"><span class="admin-icon">${icon('admin')}</span>
   <div><h2>${trHtml("État technique")}</h2><p>${trHtml("Versions et sauvegarde de maintenance du serveur.")}</p></div>
   ${button('technical',l10n("État technique et imports"),'review')}
  </div>
  <div role="status" data-admin-diagnostics><p>${trHtml("Lecture des informations…")}</p></div>
 </article>`
}

function correctionsCard(){
 const e=S.data.view?.exercise
 return `<article><div class="admin-flex">
   <span class="admin-icon">${icon('history')}</span>
   <div><h2>${trHtml("Historique et corrections")}</h2>
    <p>${e?`${trHtml("Exercice")} ${esc(e.id)} · ${trHtml(e.state)}`:l10n("Ces outils seront disponibles dès la création d’un exercice.")}</p>
   </div></div>
  ${e?`<div class="admin-line"><p>${trHtml("Consultez les modifications et restaurez une version si nécessaire.")}</p>
   ${button('historyPage',l10n("Journal et restaurations"),'history')}</div>
   ${canEdit()?`<div class="admin-line"><p>${trHtml("Vérifiez les corrections proposées pour les réponses et notes du Conseil.")}</p>
    ${button('import:field',l10n("Corriger depuis un fichier JSON"),'document')}</div>`:''}`:
   `<div class="admin-line">${button('yearPage',l10n("Exercices et publication"),'year')}</div>`}
 </article>`
}

function setup(){
 const root=$('[data-admin-page]')
 if(!root)return
 setupSessionSettings(root)
 setupLanguage(root)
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
  mail.textContent=active?l10n("Activée"):l10n("Désactivée")
  mail.classList.toggle('is-on',active)
 }
 root.addEventListener('smtp-saved',e=>{mailSaved=true;mailState(e.detail)})
 const loadInfo=()=>{
  if(diagnostics)return
  const area=root.querySelector('[data-admin-diagnostics]')
  diagnostics=api('technical').then(t=>{
   if(!root.isConnected)return
   if(!mailSaved)mailState(t.mail)
   const values=[[document.documentElement.dataset.appName,t.release],['PHP',t.php],[t.driver,t.databaseVersion],[l10n("Imports actifs"),t.imports.length]]
   area.innerHTML=`<dl class="admin-metrics">${values.map(([k,v])=>`<div><dt>${esc(k)}</dt><dd>${esc(v)}</dd></div>`).join('')}</dl>
    <small>${t.backup?(l10n("Dernière sauvegarde de maintenance le")+" ")+date(t.backup):l10n("Aucune sauvegarde de maintenance enregistrée.")} ${trHtml("Les sauvegardes téléchargées manuellement sont indépendantes.")}</small>`
  }).catch(()=>{
   if(!mailSaved)mail.textContent=l10n("État indisponible")
   area.textContent=l10n("Informations techniques indisponibles. Rouvrez la rubrique pour réessayer.")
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
   if(node.querySelector('[data-releases]'))loadUpdates(!node.hidden)
   if(!node.hidden){
    count++
    if(id==='system'||id==='services')loadInfo()
   }
  }
  matches.hidden=!query||!count
  matches.textContent=query?`${count} ${l10n(count>1?"rubriques trouvées dans l’administration":"rubrique trouvée dans l’administration")}`:''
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
  ['home',l10n("utilisateurs comptes connexion accès droits rôles profils membres identifiants mot de passe wordpress locaux local administrateur conseil copropriétaire syndic installation déconnexion session expiration délai inactivité durée minutes heures")+(S.data.authMode==='wordpress_oidc'?(" "+l10n("version extension connecteur mise à jour manuelle plugin zip")):''),accountsAdmin()],
  ['home',l10n("fonctionnalités modules options activer désactiver outils masquer kanban réunion assemblée générale syndic budget documents comparatifs économies patrimoine analyses questions suggestions revue des comptes actions contrats mandats travaux devis chantiers notifications rappels"),moduleSettings()],
  ['home',l10n("marque blanche identité apparence charte graphique thème couleurs logo personnalisation résidence nom portail"),brandingCard()],
  ['home',l10n("langue par défaut traduction language français english italiano español deutsch português"),languageCard()],
  ['years',l10n("exercice publier publication archiver brouillon repasser droits du conseil autorisation dates export exporter créer"),exerciseCard()],
  ['years',l10n("sauvegardes exercices télécharger chiffrée importer archive restaurer récupération pdf mot de passe backup"),backupSettings()],
  ['services',l10n("messagerie envoi courriels e-mails emails smtp serveur rappels notifications"),mailCard()],
  ['services',l10n("intelligence artificielle ia mcp codex claude assistant accès lecture seule jeton révoquer connecter autoriser conseil délégation pdf kpi alertes diagnostic propositions écriture brouillon dépenses budgets actions questions contrats travaux économies"),mcpReadAdmin()],
  ['services',l10n("intelligence artificielle ia mcp connecteur analyses suggestions reclassement destination service paramètres"),mcpAdmin()],
  ['system',l10n("mise à jour mises à jour automatique versions série migration prérequis github docker wordpress correctifs tâche cron notifications e-mails"),updatesCard()],
  ['system',l10n("technique état serveur sqlite mariadb base données php versions diagnostic imports"),diagnosticsCard()],
  ['system',l10n("historique journal audit restaurations annuler corrections json"),correctionsCard()]
 ]
 queueMicrotask(setup)
 return `<div class="admin-space" data-admin-page>
  <div class="admin-banner illustrated-band">
   <div><div class="eyebrow">${esc(document.documentElement.dataset.residence)}</div><h1>${trHtml("Administration")}</h1></div>
   <div class="admin-search">${icon('search')}<input type="search" aria-label="${trHtml("Rechercher un réglage")}" placeholder="${trHtml("Rechercher un réglage…")}" autocomplete="off" spellcheck="false">
    <button type="button" aria-label="${trHtml("Effacer la recherche")}" data-admin-clear hidden>${icon('close')}</button>
   </div>
   ${bannerArt('admin')}
  </div>
  <div class="admin-rail" role="group" aria-label="${trHtml("Rubriques de l’administration")}">
   ${groups.map(([id,name,detail,symbol])=>`<button type="button" data-admin-section="${id}" aria-controls="admin-results">
    <span>${icon(symbol)}</span><strong>${esc(name)}</strong><small>${esc(detail)}</small>
   </button>`).join('')}
  </div>
  <button type="button" data-admin-pending hidden>${icon('flag')} ${trHtml("Fonctionnalités modifiées · Revoir les changements")} ${icon('arrow')}</button>
  <div id="admin-results">
   <p role="status" data-admin-matches hidden></p>
   ${entries.map(([section,keywords,body])=>`<div data-admin-item="${section}" data-keywords="${esc(keywords)}">${body}</div>`).join('')}
   <article class="admin-empty" data-admin-empty hidden><h2>${trHtml("Aucun réglage trouvé")}</h2><p>${trHtml("Essayez « sauvegarde », « utilisateur » ou « Codex ».")}</p>
    <button type="button">${trHtml("Effacer le filtre")}</button></article>
  </div>
  <div class="admin-project">
   <span>${trHtml("Version")} ${esc(document.querySelector('meta[name="copro-finance-version"]').content)}</span>
   <a href="https://github.com/MikaPST/copro-finance" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer"
      aria-label="${trHtml("Copro Finance sur GitHub (nouvel onglet)")}">${trHtml("Copro Finance sur GitHub")} <span aria-hidden="true">↗</span></a>
  </div>
 </div>`
}
