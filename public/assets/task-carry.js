import {t as l10n, trHtml} from './i18n.js'
import {$,api,state as S,enabled,esc,date,icon,modal,notify} from './ui.js'
import {taskBadges,paintTaskLabels} from './task-labels.js'

const destinationName=d=>`${d.create?l10n("Créer le brouillon"):'Brouillon'} ${d.id}`
function rows(preview){
 const {target,items}=preview
 return items.map(({data:d,due,suggested,duplicate},index)=>{
  const checked=!duplicate&&d.status!=='Terminé'
  return `<div class="carry-row" data-carry-row="${index}">
   <label class="carry-task">
    <input type="checkbox" data-carry-pick ${duplicate?'disabled':checked?'checked':''} aria-label="${trHtml("Reporter")} ${esc(d.title)}">
    <span><b>${esc(d.title)}</b>
     <small>${esc(d.owner)||l10n("Non attribuée")} · ${trHtml(d.status)} ${trHtml("· Priorité")} ${esc(l10n(d.priority).toLocaleLowerCase())}</small>
     ${taskBadges(d)}
    </span>
   </label>
   ${duplicate?`<span class="carry-duplicate">${esc(duplicate)}</span>`:`<label class="carry-date">${trHtml("Nouvelle échéance")}
    <input type="date" data-carry-due aria-label="${trHtml("Échéance de")} ${esc(d.title)}" value="${esc(suggested)}"
     min="${esc(target.start)}" max="${esc(target.end)}" ${checked?'':'disabled'} ${due?'required':''}>
    <small>${due?(l10n("Initialement le")+" ")+date(due):l10n("Date à définir si nécessaire")}</small></label>`}
  </div>`
 }).join('')
}
function body(source,preview){
 return `<section class="task-carry">
  <div class="carry-destination">
   <div><small>${trHtml("Exercice de départ")}</small><strong>${esc(source.id)}</strong><small>${esc(source.state)}</small></div>
   ${icon('arrow')}
   <label>${trHtml("Exercice de destination")}
    <select data-carry-target>${preview.destinations.map(d=>`<option value="${esc(d.id)}">${esc(destinationName(d))}</option>`).join('')}</select>
    <small data-carry-dates></small>
   </label>
  </div>
  <p>${trHtml("Les copies gardent leur responsable, priorité, statut, description, étiquettes et étapes. Les pièces, photos, commentaires, liens et données comptables restent dans l’exercice de départ.")}</p>
  <div class="carry-selection">
   <div role="group" aria-label="${trHtml("Sélection rapide")}">
    <button type="button" data-carry-choice="pending">${trHtml("Non terminées")}</button>
    <button type="button" data-carry-choice="all">${trHtml("Toutes")}</button>
    <button type="button" data-carry-choice="none">${trHtml("Aucune")}</button>
   </div>
   <b data-carry-count role="status"></b>
  </div>
  <div class="carry-list" data-carry-list></div>
  <p data-carry-note></p>
 </section>`
}

export async function openCarry(){
 const source=S.data.view?.exercise
 if(!source||!S.data.user.admin||!enabled('action'))return
 const request={source:source.id,sourceRev:source.rev}
 const current=()=>S.id===source.id&&S.data.view?.exercise.rev===source.rev
 const read=destination=>api('actionCarry',{...request,destination})
 let preview=await read()
 if(!current())return notify(l10n("L’exercice a changé. Rouvrez le report."))
 if(!preview.destinations.length)return modal(l10n("Reporter les actions"),`<p>${trHtml("Aucun brouillon ultérieur disponible. Vérifiez les dates et l’état des exercices avant de préparer le suivant.")}</p>`)
 if(!preview.items.length)return modal(l10n("Reporter les actions"),`<p>${trHtml("Aucune action à reporter dans cet exercice.")}</p>`)
 let busy=false
 const drafts=new Map()
 const draftKey=()=>[preview.target.id,preview.target.create,preview.target.rev].join('.')
 modal(l10n("Reporter les actions"),body(source,preview),async()=>{
  if(busy||!current()||preview.target.id!==select.value)throw Error(l10n("La destination a changé. Vérifiez le report."))
  const {target}=preview
  const items=selection()
  if(!items.length)throw Error(l10n("Sélectionnez au moins une action."))
  busy=true
  select.disabled=true
  root.inert=true
  try{
   const result=await api('actionCarry',{...request,destination:target.id,destinationRev:target.rev,create:target.create,confirm:true,items})
   const message=`${result.count} ${result.count===1?l10n("action reportée"):l10n("actions reportées")} ${l10n("dans le brouillon")} ${result.id}.`
   try{await S.load(result.id);notify(message)}
   catch{notify(message+(" "+l10n("Actualisez le tableau pour voir les copies.")))}
  }finally{busy=false;select.disabled=false;root.inert=false}
 },l10n("Confirmer le report"))
 const dialog=$('#dialog'),root=dialog.querySelector('.task-carry')
 const find=selector=>root.querySelector(selector)
 const select=find('[data-carry-target]'),list=find('[data-carry-list]')
 const submit=dialog.querySelector('footer .primary')
 function selection(){
  const result=[]
  for(const row of list.children){
   const pick=row.querySelector('[data-carry-pick]')
   if(pick.disabled||!pick.checked)continue
   const {id,rev}=preview.items[Number(row.dataset.carryRow)]
   result.push({id,rev,due:row.querySelector('[data-carry-due]').value})
  }
  return result
 }
 function update(mode){
  let count=0,all=true,pending=true,available=0
  for(const row of list.children){
   const item=preview.items[Number(row.dataset.carryRow)]
   if(item.duplicate)continue
   available++
   const pick=row.querySelector('[data-carry-pick]')
   const open=item.data.status!=='Terminé'
   if(mode)pick.checked=mode==='all'||mode==='pending'&&open
   if(pick.checked)count++
   else all=false
   if(pick.checked!==open)pending=false
   row.querySelector('[data-carry-due]').disabled=!pick.checked
  }
  const active=!count?'none':pending?'pending':all?'all':''
  for(const button of root.querySelectorAll('[data-carry-choice]')){
   button.setAttribute('aria-pressed',String(button.dataset.carryChoice===active))
   button.disabled=!available
  }
  find('[data-carry-count]').textContent=`${count} ${count>1?l10n("actions sélectionnées"):l10n("action sélectionnée")} ${l10n("sur")} ${preview.items.length}`
  const {target}=preview
  find('[data-carry-note]').textContent=!available?l10n("Ces actions ont déjà été reportées. Vérifiez aussi la corbeille du brouillon."):
   !count?l10n("Cochez les actions à reporter. Les actions terminées sont exclues par défaut."):
    (target.create?(l10n("Le brouillon")+" ")+target.id+(" "+l10n("sera créé à la confirmation.")+" "):'')+l10n("Vérifiez les échéances proposées pour cette période.")
  submit.disabled=!count
 }
 function refresh(){
  const {target}=preview
  select.value=target.id
  find('[data-carry-dates]').textContent=`${l10n('Du')} ${date(target.start)} ${l10n("au")} ${date(target.end)}`
  list.innerHTML=rows(preview)
  paintTaskLabels(list)
  const saved=drafts.get(draftKey())
  if(saved)for(const row of list.children){
   const item=preview.items[Number(row.dataset.carryRow)]
   if(item.duplicate)continue
   row.querySelector('[data-carry-pick]').checked=saved.has(item.id)
   if(saved.has(item.id))row.querySelector('[data-carry-due]').value=saved.get(item.id)
  }
  dialog.querySelector('.warn').textContent=''
  list.scrollTop=0
  update()
 }
 list.onchange=e=>{if(e.target.matches('[data-carry-pick]'))update()}
 for(const button of root.querySelectorAll('[data-carry-choice]'))button.onclick=()=>update(button.dataset.carryChoice)
 select.onchange=async()=>{
  if(busy)return
  drafts.set(draftKey(),new Map(selection().map(item=>[item.id,item.due])))
  busy=submit.disabled=select.disabled=true
  root.setAttribute('aria-busy','true')
  list.inert=true
  try{
   const next=await read(select.value)
   if(!root.isConnected)return
   if(!current()||next.target?.id!==select.value)throw Error(l10n("Le choix a changé. Rouvrez le report."))
   preview=next
   refresh()
  }catch(error){
   if(!root.isConnected)return
   select.value=preview.target.id
   update()
   dialog.querySelector('.warn').textContent=error.message
  }finally{busy=select.disabled=false;list.inert=false;root.removeAttribute('aria-busy')}
 }
 refresh()
}
