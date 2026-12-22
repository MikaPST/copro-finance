import {$,api,state as S,enabled,esc,date,icon,modal,notify} from './ui.js'
import {taskBadges,paintTaskLabels} from './task-labels.js'

const destinationName=d=>`${d.create?'Créer le brouillon':'Brouillon'} ${d.id}`
function rows(preview){
 const {target,items}=preview
 return items.map(({data:d,due,suggested,duplicate},index)=>{
  const checked=!duplicate&&d.status!=='Terminé'
  return `<div class="carry-row" data-carry-row="${index}">
   <label class="carry-task">
    <input type="checkbox" data-carry-pick ${duplicate?'disabled':checked?'checked':''} aria-label="Reporter ${esc(d.title)}">
    <span><b>${esc(d.title)}</b>
     <small>${esc(d.owner)||'Non attribuée'} · ${esc(d.status)} · Priorité ${esc(d.priority.toLocaleLowerCase('fr'))}</small>
     ${taskBadges(d)}
    </span>
   </label>
   ${duplicate?`<span class="carry-duplicate">${esc(duplicate)}</span>`:`<label class="carry-date">Nouvelle échéance
    <input type="date" data-carry-due aria-label="Échéance de ${esc(d.title)}" value="${esc(suggested)}"
     min="${esc(target.start)}" max="${esc(target.end)}" ${checked?'':'disabled'} ${due?'required':''}>
    <small>${due?'Initialement le '+date(due):'Date à définir si nécessaire'}</small></label>`}
  </div>`
 }).join('')
}
function body(source,preview){
 return `<section class="task-carry">
  <div class="carry-destination">
   <div><small>Exercice de départ</small><strong>${esc(source.id)}</strong><small>${esc(source.state)}</small></div>
   ${icon('arrow')}
   <label>Exercice de destination
    <select data-carry-target>${preview.destinations.map(d=>`<option value="${esc(d.id)}">${esc(destinationName(d))}</option>`).join('')}</select>
    <small data-carry-dates></small>
   </label>
  </div>
  <p>Les copies gardent leur responsable, priorité, statut, description, étiquettes et étapes. Les pièces, photos, commentaires, liens et données comptables restent dans l’exercice de départ.</p>
  <div class="carry-selection">
   <div role="group" aria-label="Sélection rapide">
    <button type="button" data-carry-choice="pending">Non terminées</button>
    <button type="button" data-carry-choice="all">Toutes</button>
    <button type="button" data-carry-choice="none">Aucune</button>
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
 if(!current())return notify('L’exercice a changé. Rouvrez le report.')
 if(!preview.destinations.length)return modal('Reporter les actions','<p>Aucun brouillon ultérieur disponible. Vérifiez les dates et l’état des exercices avant de préparer le suivant.</p>')
 if(!preview.items.length)return modal('Reporter les actions','<p>Aucune action à reporter dans cet exercice.</p>')
 let busy=false
 const drafts=new Map()
 const draftKey=()=>[preview.target.id,preview.target.create,preview.target.rev].join('.')
 modal('Reporter les actions',body(source,preview),async()=>{
  if(busy||!current()||preview.target.id!==select.value)throw Error('La destination a changé. Vérifiez le report.')
  const {target}=preview
  const items=selection()
  if(!items.length)throw Error('Sélectionnez au moins une action.')
  busy=true
  select.disabled=true
  root.inert=true
  try{
   const result=await api('actionCarry',{...request,destination:target.id,destinationRev:target.rev,create:target.create,confirm:true,items})
   const message=`${result.count} ${result.count===1?'action reportée':'actions reportées'} dans le brouillon ${result.id}.`
   try{await S.load(result.id);notify(message)}
   catch{notify(message+' Actualisez le tableau pour voir les copies.')}
  }finally{busy=false;select.disabled=false;root.inert=false}
 },'Confirmer le report')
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
  find('[data-carry-count]').textContent=`${count} ${count>1?'actions sélectionnées':'action sélectionnée'} sur ${preview.items.length}`
  const {target}=preview
  find('[data-carry-note]').textContent=!available?'Ces actions ont déjà été reportées. Vérifiez aussi la corbeille du brouillon.':
   !count?'Cochez les actions à reporter. Les actions terminées sont exclues par défaut.':
    (target.create?'Le brouillon '+target.id+' sera créé à la confirmation. ':'')+'Vérifiez les échéances proposées pour cette période.'
  submit.disabled=!count
 }
 function refresh(){
  const {target}=preview
  select.value=target.id
  find('[data-carry-dates]').textContent=`Du ${date(target.start)} au ${date(target.end)}`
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
   if(!current()||next.target?.id!==select.value)throw Error('Le choix a changé. Rouvrez le report.')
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
