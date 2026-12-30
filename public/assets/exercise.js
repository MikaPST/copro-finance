import {t as l10n, trHtml, locale, unitLabel} from './i18n.js'
import {preferenceKey} from './preferences.js'
import {bannerArt} from './section-art.js'
import {$,api,button,date,esc,field,icon,modal,money,notify,state as S,table} from './ui.js'
import {importGuide,importStatus,periodText} from './import-guide.js'

const iso=d=>d.toISOString().slice(0,10)
const dated=s=>/^\d{4}-\d{2}-\d{2}$/.test(s||'')&&Number.isFinite(Date.parse(s))&&iso(new Date(s))===s
const periodId=(start,end)=>dated(start)&&dated(end)?start.slice(0,4)+'-'+end.slice(0,4):''
function twelveMonths(start){
 const stop=new Date(start)
 stop.setUTCFullYear(stop.getUTCFullYear()+1)
 stop.setUTCDate(stop.getUTCDate()-1)
 return iso(stop)
}
// La première année d'une résidence peut être courte. Partir de la clôture
// effective et proposer douze mois, avec des dates modifiables.
export function nextPeriod(years){
 const last=years.filter(y=>dated(y.end)).sort((a,b)=>b.end.localeCompare(a.end))[0]
 if(!last||last.end.startsWith('9999'))return {start:'',end:'',copy:'',scope:''}
 const start=iso(new Date(Date.parse(last.end)+86400000))
 return {start,end:twelveMonths(start),copy:last.id,scope:last.scope||''}
}
export function checkPeriod(years,start,end){
 const id=periodId(start,end)
 if(!id)return {error:l10n("Renseignez les deux dates de l’exercice.")}
 if(start>=end)return {error:l10n("La clôture doit suivre la date de début.")}
 if(years.some(y=>y.id===id))return {error:'L’exercice '+id+(" "+l10n("existe déjà. Vous pouvez l’ouvrir depuis la liste."))}
 const overlap=years.find(y=>dated(y.start)&&dated(y.end)&&y.start<=end&&y.end>=start)
 const warning=overlap?(l10n("Ces dates chevauchent l’exercice")+" ")+overlap.id+l10n(". Vérifiez la période avant de créer le brouillon."):
   end!==twelveMonths(start)?l10n("Cette période diffère de douze mois. Vérifiez les dates avant de comparer les exercices."):''
 return {id,warning}
}
// Une période est toujours celle du syndic, même lorsque le premier exercice est plus court.
const days=(start,end)=>dated(start)&&dated(end)&&start<=end?(Date.parse(end)-Date.parse(start))/86400000+1:null
const lengthText=e=>{
 const n=days(e.start,e.end)
 return n?`${n} ${l10n("jour")}${n===1?'':'s'}`:l10n("Dates à vérifier")
}
const shortTitle=e=>{
 const title=(e.title||'').trim()
 if(!title||title===e.id||title===(l10n("Exercice")+" ")+e.id)return ''
 for(const sep of [' · ',' – ',' — ',' - ']){
  if(title.endsWith(sep+e.id))return title.slice(0,-(sep+e.id).length)
 }
 return title
}
const badge=state=>`<b class="year-badge" data-state="${esc(state)}">${trHtml(state)}</b>`
const restoreButton=()=>button('transferImport',l10n("Restaurer une sauvegarde"),'upload','year-restore')

function firstExercise(user){
 const admin=user.admin
 const title=admin?l10n("Préparez votre premier exercice"):user.edit?l10n("Aucun exercice ouvert"):l10n("Aucun exercice publié")
 const intro=admin?l10n("Commencez par les dates indiquées sur le relevé du syndic. Vous pourrez ensuite ajouter les documents et vérifier les chiffres."):
  user.edit?l10n("Un administrateur doit créer le premier exercice. Vous pourrez ensuite y déposer les pièces du syndic."):
   l10n("Dès la première publication du Conseil, vous retrouverez ici les comptes de votre copropriété.")
 const steps=[
  ['year',l10n("Définir la période"),l10n("Vérifiez les dates de début et de clôture. Elles peuvent couvrir deux années civiles.")],
  ['document',l10n("Ajouter les documents"),l10n("Déposez le budget et le relevé des dépenses. Relisez les montants proposés avant de les intégrer.")],
  ['review',l10n("Vérifier et publier"),l10n("Comparez les dépenses au budget. Les copropriétaires verront les indicateurs après publication.")],
 ]
 return `<section class="year-welcome">
  <div class="year-band illustrated-band">
   <div><div class="year-kicker">${icon('year')} ${admin?l10n("Premiers pas"):l10n("Suivi de la copropriété")}</div>
    <h2>${title}</h2><p>${intro}</p>
    ${admin?`<div class="year-buttons">${button('create',l10n("Créer un exercice"),'add','year-main')}${restoreButton()}</div>`:''}
   </div>${bannerArt('year')}
  </div>
  ${admin?`<ol class="year-steps">${steps.map(([ic,label,help],i)=>`<li>
    <span>${icon(ic)}</span><div><small>${trHtml("Étape")} ${i+1}</small><h3>${label}</h3><p>${help}</p></div>
   </li>`).join('')}</ol>
   <div class="year-privacy">${icon('lock')} <span>${trHtml("Le brouillon reste privé. Vous choisissez les justificatifs à partager lors de la publication.")}</span></div>`:''}
 </section>`
}

function yearList(years,id){
 return `<article class="year-list">
  <div class="row"><h2>${trHtml("Exercices disponibles")} <span>${years.length}</span></h2>
   ${years.length>4?`<label class="year-filter">${icon('search')}<input type="search" aria-label="${trHtml("Rechercher un exercice")}" placeholder="${trHtml("Année, nom ou état")}" maxlength="80"></label>`:''}
  </div>
  <table aria-label="${trHtml("Choisir un exercice")}">
   <thead><tr><th>${trHtml("Exercice")}</th><th>${trHtml("Période comptable")}</th><th>${trHtml("État")}</th><th><span>${trHtml("Accès")}</span></th></tr></thead>
   <tbody>${years.map(y=>{
    const active=y.id===id
    const detail=esc(shortTitle(y))
    return `<tr class="${active?'year-current':''}">
     <th scope="row"><div><span class="year-symbol">${icon('year')}</span>
      <span>${esc(y.id)}${detail?`<small>${detail}</small>`:''}</span></div></th>
     <td>${periodText(y)}<small>${lengthText(y)}</small></td>
     <td>${badge(y.state)}</td>
     <td>${active?`<span class="year-now" aria-current="true">${icon('checked')}${trHtml("Sélectionné")}</span>`:
      `<button type="button" data-act="year:${esc(y.id)}" aria-label="${trHtml("Ouvrir l’exercice")} ${esc(y.id)}">${trHtml("Ouvrir")} ${icon('arrow')}</button>`}</td>
    </tr>`
   }).join('')}</tbody>
  </table><p class="year-none" role="status" hidden>${trHtml("Aucun exercice ne correspond à la recherche.")}</p>
 </article>`
}

export function filterYears(){
 const input=$('.year-filter input')
 if(!input)return
 const fold=s=>s.toLocaleLowerCase('fr').normalize('NFD').replace(/\p{M}/gu,'')
 const rows=[...document.querySelectorAll('.year-list tbody tr')]
 input.oninput=()=>{
  const text=fold(input.value.trim())
  for(const row of rows)row.hidden=!fold(row.textContent).includes(text)
  $('.year-none').hidden=rows.some(row=>!row.hidden)
 }
}

function selectedYear(view,user,policy){
 const e=view.exercise
 const draft=user.edit&&e.state==='Brouillon'
 const current=importStatus(view)
 const next=draft&&!current.ready?(current.documents?l10n("Vérifier les documents"):l10n("Ajouter les documents")):l10n("Voir les indicateurs")
 const details=shortTitle(e)
 const scope=user.edit?e.scope||l10n("Périmètre à préciser"):e.scope
 const amount=n=>n==null?l10n("Données non disponibles"):money(n)
 const diff=current.ready?current.actual-current.budget:null
 return `<article class="exercise-selected" tabindex="-1">
  <div class="year-band illustrated-band">
   <div>
    <div class="year-kicker">${icon('year')} ${trHtml("Exercice sélectionné")} ${badge(e.state)}</div>
    <h2>${esc(e.id)}${details?`<span>${esc(details)}</span>`:''}</h2>
    <p>${periodText(e)} · ${lengthText(e)}</p>
    <div class="year-buttons"><a class="btn year-main" href="#${draft&&!current.ready?'document':'home'}">${next}${icon('arrow')}</a></div>
   </div>
   ${bannerArt('year')}
  </div>
  <div class="year-info">
   ${draft?draftGuide(view):`<dl class="year-figures">
    <div><dt>${trHtml("Budget de référence")}</dt><dd>${amount(current.budget)}</dd></div>
    <div><dt>${trHtml("Charges courantes")}</dt><dd>${amount(current.actual)}</dd></div>
    <div><dt>${trHtml("Écart au budget")}</dt><dd>${diff>0?'+':''}${amount(diff)}</dd></div>
   </dl>`}
   ${scope||user.edit?`<div class="year-scope"><span>${esc(scope)}</span>${user.edit?`<small>${trHtml("Révision")} ${esc(e.rev)}</small>`:''}</div>`:''}
   ${publicationNotice(view,user)}
   ${user.edit?exerciseActions(e,policy,user,view.hasPublication):''}
  </div>
 </article>`
}

export function exercises(){
 const {user,years,view,lifecycle}=S.data
 const log=user.admin?deletionLog(lifecycle):''
 if(!years.length)return firstExercise(user)+log
 return `<section class="year-page">
  ${view?selectedYear(view,user,lifecycle):''}
  ${yearList(years,view?.exercise.id)}${log}
 </section>`
}

export function openNewExercise(){
 const {years,user}=S.data
 if(!user.admin)return
 const initial=nextPeriod(years)
 const titleFor=id=>id?(l10n("Exercice")+" ")+id:''
 let auto=titleFor(periodId(initial.start,initial.end))
 const copyOptions=[['',l10n("Partir d’une structure vide")],...years.map(y=>[y.id,(l10n("Reprendre les libellés de")+" ")+y.id])]
 const intro=initial.start?l10n("Les dates proposées suivent la dernière clôture. Vous pouvez les modifier."):l10n("Indiquez les dates du premier exercice.")
 modal(l10n("Créer un exercice"),`
  <div class="year-form-intro">${icon('year')}<div><b>${trHtml("Période comptable")}</b><small>${intro} ${trHtml("Utilisez les dates du relevé du syndic.")}</small></div></div>
  <div class="formgrid">${field('start',l10n("Début"),initial.start,'date',true)}${field('end',l10n("Clôture"),initial.end,'date',true)}</div>
  <div aria-live="polite" id="exercise-preview"></div>
  ${field('title',l10n("Nom de l’exercice"),auto,'text',true)}
  <div class="year-structure">
  ${years.length?field('copy',l10n("Postes budgétaires et libellés des justificatifs"),initial.copy,copyOptions):'<input type="hidden" name="copy" value="">'}
  ${field('scope',l10n("Que couvrent ces comptes ? (facultatif)"),initial.scope)}
  <small>${trHtml("Par exemple, les charges courantes de toute la résidence, hors travaux.")}</small>
  </div>
  <p class="caption">${trHtml("Le brouillon reste réservé au Conseil et aux administrateurs.")}${years.length?(" "+l10n("Seuls les libellés sont repris si vous choisissez un exercice.")):''}</p>`,
 async p=>{
  const {id,error}=checkPeriod(years,p.start,p.end)
  if(error)throw Error(error)
  if(!p.title.trim())throw Error(l10n("Indiquez un nom pour cet exercice."))
  const created=await api('create',{...p,id})
  try{
   if(S.page==='year')history.replaceState(null,'',location.pathname+location.search+'#year')
   await S.load(created.id)
   notify(("Brouillon"+" ")+created.id+(" "+l10n("créé.")))
  }catch{
   notify(("Brouillon"+" ")+created.id+(" "+l10n("créé. Actualisez la liste pour l’ouvrir.")))
  }
 },l10n("Créer le brouillon"))
 const form=$('#dialog form'),{start,end,title,copy,scope}=form.elements
 const preview=$('#exercise-preview')
 function refresh(){
  if(!start.value||!end.value){
   preview.textContent=l10n("Le nom de l’exercice sera proposé à partir des deux dates.")
   return
  }
  const {id,error,warning}=checkPeriod(years,start.value,end.value)
  if(error){preview.innerHTML='<p class="warn">'+esc(error)+'</p>';return}
  if(title.value===auto||!title.value)title.value=auto=titleFor(id)
  const model=copy.value?(l10n("Libellés repris de")+" ")+copy.value+'.':l10n("Aucun montant prérempli.")
  preview.innerHTML=`<p><b>${esc(id)}</b> · ${lengthText({start:start.value,end:end.value})} · ${esc(model)}</p>`+
   (warning?'<p class="year-warning">'+esc(warning)+'</p>':'')
 }
 let oldScope=scope.value
 copy.onchange=()=>{
  const text=years.find(y=>y.id===copy.value)?.scope||''
  if(scope.value===oldScope)scope.value=text
  oldScope=text
  refresh()
 }
 start.onchange=()=>{
  if(dated(start.value)&&(!end.value||end.value===start.dataset.suggested)){
   end.value=twelveMonths(start.value)
   start.dataset.suggested=end.value
  }
  refresh()
 }
 start.dataset.suggested=initial.end
 end.onchange=refresh
 refresh()
}
export function publicationNotice(view,user){
 if(!user.edit||!view.publicationWithoutFigures)return ''
 const advice={
  'Brouillon':user.admin?l10n("Vérifiez le brouillon, puis choisissez « Soumettre à validation » et enfin « Publier »."):
   l10n("Vérifiez le brouillon avec le Conseil. Un administrateur pourra ensuite le soumettre à validation puis le publier."),
  'En validation':user.admin?l10n("Vérifiez les montants avant de choisir « Publier »."):
   l10n("Après vérification des montants, demandez à un administrateur de publier l’exercice."),
  'Publié':user.admin?l10n("Vérifiez les montants avant de les actualiser."):
   l10n("Après vérification, demandez à un administrateur d’actualiser les indicateurs.")
 }[view.exercise.state]
 return advice?`<p class="notice" data-publication-gap><strong>${trHtml("Les copropriétaires voient encore une version sans chiffres.")}</strong><br>${advice}</p>`:''
}
export function exerciseActions(e,policy,user,hasPublication){
 const reopen=button('transition:Brouillon',l10n("Repasser en brouillon"),'undo','primary')
 if(e.state==='Publié'){
  if(!user.admin&&!user.canReopen)return `<p class="caption">${trHtml("Pour corriger cet exercice, demandez à un administrateur de le repasser en brouillon ou de vous y autoriser dans « Droits du conseil ».")}</p>`
  const permissions=user.admin?button('reopenAccess',l10n("Droits du conseil"),'lock'):''
  const other=user.admin?`${policy?.needsIndicators?button('transition:Publié',l10n("Actualiser les indicateurs")):''}${button('metadata',l10n("Dates et périmètre"))}${button('transition:Archivé',l10n("Archiver"))}`:''
  return `<div class="actions year-reopen">${reopen}${permissions}${other}</div>
   <p class="caption">${trHtml("Les copropriétaires gardent accès à la dernière version publiée pendant les corrections.")}</p>
   ${policy?.needsIndicators?`<p class="caption">${trHtml("Actualisez les indicateurs pour compléter cette ancienne publication. Les droits d’accès aux documents restent inchangés.")}</p>`:''}`
 }
 const published=hasPublication||policy?.everPublished
 const visible=published&&e.state!=='Archivé'?l10n("Cet exercice a déjà été publié. Les copropriétaires gardent accès à la dernière version jusqu’à la prochaine publication."):''
 if(!user.admin)return visible?`<p class="caption">${visible}</p>`:''
 const choices={
  'Brouillon':[["En validation",l10n("Soumettre à validation")],['Archivé',l10n("Archiver")]],
  'En validation':[['Publié',l10n("Publier")],['Brouillon',l10n("Renvoyer en brouillon")]],
  'Archivé':[]
 }
 const actions=(choices[e.state]||[]).map(([state,label])=>button('transition:'+state,label,'',["En validation",'Publié'].includes(state)?'primary':'')).join('')
 const remove=policy?.canDelete?button('deleteExercise',l10n("Supprimer le brouillon"),'','remove-draft'):''
 const reason=e.state==='Archivé'?l10n("Archive en lecture seule. Cet exercice reste accessible au conseil."):
  e.state==='En validation'?visible||l10n("Pour archiver cet exercice, renvoyez-le d’abord en brouillon."):
  published?visible:
  policy?.canDelete?l10n("L’archivage conserve les données en lecture seule. La suppression retire le brouillon et inscrit l’opération dans le journal d’audit."):''
 const controls=e.state==='Archivé'?'':`<div class="actions">${button('metadata',l10n("Dates et périmètre"))}${actions}${remove}</div>`
 return `${controls}
 ${reason?`<p class="caption">${reason}</p>`:''}`
}
const paris=new Intl.DateTimeFormat(locale,{timeZone:'Europe/Paris',dateStyle:'short',timeStyle:'medium'})
export function deletionLog(policy){
 const entries=policy?.deletions||[]
 if(!entries.length)return ''
 return `<details class="dash-more" data-deletions><summary>${trHtml("Journal d’audit · Suppressions récentes (")}${entries.length})</summary>
 ${table([l10n("Exercice supprimé"),l10n("Date et heure de Paris"),l10n("Auteur"),l10n("Révision")],entries.map(r=>[
  esc(r.exercise),paris.format(new Date(r.changed)),esc(r.author_name||(l10n("Compte n°")+" ")+r.author),esc(r.rev)
 ]))}</details>`
}
function checkSelected(id){
 if(S.locked||S.id!==id||S.data.view?.exercise.id!==id)throw Error(l10n("L’exercice a changé. Vérifiez la sélection puis recommencez."))
}
export async function reopenAccess(){
 const {id,rev,state}=S.data.view.exercise
 if(!S.data.user.admin||state!=='Publié')return
 const {members,selected,rev:current}=await api('reopenAccess')
 checkSelected(id)
 if(current!==rev)throw Error(l10n("L’exercice a changé. Actualisez la page."))
 const choices=members.map(member=>`<label>
  <input type="checkbox" name="member" value="${esc(member.id)}" ${selected.includes(member.id)?'checked':''}>
  <span>${esc(member.name)}</span></label>`).join('')
 const inactive=selected.filter(key=>!members.some(member=>member.id===key)).length
 const info=S.data.authMode==='wordpress_oidc'?l10n("Les membres WordPress apparaissent après leur première connexion au portail avec le profil Conseil syndical."):l10n("Seuls les comptes actifs du conseil ayant terminé leur première connexion apparaissent ici.")
 modal((l10n("Droits du conseil ·")+" ")+id,`<div class="year-reopen-info"><b>${trHtml("Qui peut repasser cet exercice en brouillon ?")}</b>
  <p>${trHtml("Les administrateurs le peuvent toujours. Cochez les membres à autoriser pour cette publication. Décochez-les pour retirer leur droit.")}</p></div>
  ${choices?`<fieldset class="year-members"><legend>${trHtml("Membres du conseil syndical")}</legend>${choices}</fieldset>`:`<p><b>${trHtml("Aucun membre disponible pour cet exercice.")}</b></p>`}
  <p class="caption">${info}</p>
  ${inactive?`<p class="notice">${trHtml("Les autorisations des comptes indisponibles seront retirées à l’enregistrement.")}</p>`:''}
  <p>${trHtml("Le retour en brouillon met fin à ces autorisations. Seul un administrateur peut publier ou archiver l’exercice.")}</p>`,
  members.length||inactive?async(_,form)=>{
   checkSelected(id)
   const ids=new FormData(form).getAll('member').map(Number)
   const {count}=await api('reopenAccessSave',{rev,before:selected,members:ids,confirm:true})
   notify(count?`${id} · ${count} ${count>1?l10n("membres du conseil autorisés à repasser en brouillon."):l10n("membre du conseil autorisé à repasser en brouillon.")}`:(l10n("Seuls les administrateurs peuvent repasser en brouillon pour")+" ")+id+'.')
  }:null,l10n("Enregistrer les droits"))
}
export function transition(state){
 const {exercise,totals,records}=S.data.view
 const {id,rev}=exercise
 const archive=state==='Archivé'
 if(state==='Brouillon'&&exercise.state==='Publié'){
  if(!S.data.user.admin&&!S.data.user.canReopen)return
  modal((l10n("Repasser en brouillon ·")+" ")+id,`<div class="year-reopen-info"><b>${trHtml("La dernière publication reste visible")}</b>
   <p>${trHtml("Les copropriétaires continueront de voir la version publiée de")} ${esc(id)}${trHtml(". Les montants, les documents et l’historique sont conservés.")}</p></div>
   <p>${trHtml("Le conseil pourra modifier la version de travail. Un administrateur devra la publier à nouveau pour partager les corrections.")}</p>`,async()=>{
   checkSelected(id)
   await api('transition',{state,rev,confirm:true})
   await S.load(id)
   notify(id+(" "+l10n("est en brouillon. La dernière publication reste accessible.")))
  },l10n("Repasser en brouillon"))
  return
 }
 const publish=state==='Publié',refresh=publish&&exercise.state==='Publié'
 const docs=(records.document||[]).filter(r=>r.data.share===true).length
 const figures=publish?`<div class="notice"><b>${trHtml("Vue des copropriétaires ·")} ${esc(id)}</b>
  <div class="line"><span>${trHtml("Budget de référence")}</span><b>${money(totals.referenceAmount)}</b></div>
  <div class="line"><span>${trHtml("Charges courantes")}</span><b>${money(totals.budgets[1])}</b></div></div>
  <p>${trHtml("Les indicateurs et graphiques incluent toutes les écritures collectives, même si les tickets restent privés.")}</p>
  <p>${refresh?l10n("Les documents et fiches déjà partagés restent inchangés. Aucun PDF supplémentaire ne sera partagé."):
   docs?`${l10n("Seuls les PDF explicitement autorisés seront partagés (")}${docs}).`:l10n("Tous les justificatifs PDF restent privés.")}</p>`:''
 const text=archive?l10n("L’ensemble de l’exercice passera en lecture seule pour le Conseil. Il sera retiré de la vue des copropriétaires et le lien public des actions sera désactivé. Les documents et l’historique seront conservés. Cette opération est irréversible. Les actions peuvent aussi être reportées sans archiver."):
  refresh?l10n("Seuls les chiffres et les graphiques de cette publication seront actualisés."):
  publish?l10n("Je valide les réponses, la synthèse et les fiches que j’ai choisies de partager."):
  state==='Brouillon'?l10n("L’exercice pourra de nouveau être préparé et archivé."):l10n("L’exercice sera soumis à validation avant publication.")
 modal((archive?l10n("Archiver"):refresh?l10n("Actualiser les indicateurs"):publish?l10n("Publier"):state)+' · '+id,`${figures}<p>${text}</p>`,async()=>{
  checkSelected(id)
  await api('transition',{state,rev,confirm:true,refresh})
  await S.load(id)
  if(archive)notify((l10n("Exercice")+" ")+id+(" "+l10n("archivé. Les données restent en lecture seule.")))
  if(publish)notify((l10n("Indicateurs de")+" ")+id+(" "+l10n("publiés pour les copropriétaires.")))
 },archive?l10n("Archiver cet exercice"):refresh?l10n("Actualiser"):publish?l10n("Publier"):l10n("Confirmer"))
}
export function deleteExercise(){
 const {user,lifecycle:policy,view}=S.data
 if(!user.admin||!policy?.canDelete||view?.exercise.state!=='Brouillon')return
 const {id,rev,title}=view.exercise
 const {hasData,counts}=policy
 const name=`<p><b>${esc(title)}</b> · ${esc(id)}</p>`
 const quantities=[[counts.records,'fiche'],[counts.files,'fichier'],[counts.fields,'champ de revue']].filter(([n])=>n>0)
 const summary=quantities.map(([n,s])=>n+' '+(s==='champ de revue'?(n>1?l10n("champs de revue"):l10n("champ de revue")):unitLabel(n,s))).join(', ')
 const content=hasData?`<p>${trHtml("Ce brouillon contient des données.")}${summary?' '+esc(summary)+'.':''}</p>`:
  `<p>${trHtml("Ce brouillon est vide. Les éventuels libellés repris du modèle seront retirés avec lui.")}</p>`
 const warn=`<p>${trHtml("La suppression est définitive dans le portail. Une trace restera dans le journal d’audit. Pour conserver le dossier, choisissez plutôt « Archiver ».")}</p>`
 async function remove({identifier}){
  checkSelected(id)
  if(hasData&&identifier!==id)throw Error((l10n("Saisissez exactement")+" ")+id+(" "+l10n("pour confirmer.")))
  await api('deleteExercise',{rev,confirm:true,identifier})
  sessionStorage.removeItem(preferenceKey(sessionStorage,'year-'+user.id))
  try{
   await S.load('')
   notify(("Brouillon"+" ")+id+(" "+l10n("supprimé. L’opération figure dans le journal d’audit.")))
  }catch{location.replace(location.pathname+'#year')}
 }
 function confirmData(){
  modal(l10n("Confirmer la suppression · 2/2"),name+`<p>${trHtml("Le brouillon et toutes ses données seront supprimés.")}</p>
   <label>${trHtml("Recopiez")} ${esc(id)} ${trHtml("pour confirmer")}<input required name="identifier" autocomplete="off" spellcheck="false"></label>`,
   remove,l10n("Supprimer définitivement"))
  $('#dialog footer .primary').classList.add('delete-confirm')
  $('#dialog [name=identifier]').focus()
  return false
 }
 modal(l10n("Supprimer le brouillon")+(hasData?' · 1/2':''),name+content+warn,hasData?confirmData:remove,hasData?l10n("Continuer"):l10n("Supprimer le brouillon"))
 if(!hasData)$('#dialog footer .primary').classList.add('delete-confirm')
 $('#dialog footer [data-act="close"]').focus()
}
export function draftGuide(view){
 if(!view||view.exercise.state!=='Brouillon'||!S.data.user.edit)return ''
 return importGuide(view,'year')
}
