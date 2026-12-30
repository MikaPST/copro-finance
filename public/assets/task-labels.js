import {t as l10n, trHtml, unitLabel} from './i18n.js'
import {$,api,canEdit,enabled,esc,icon,modal,notify,state as S} from './ui.js'
import {tone,hex,ink,paintChip} from './task-colors.js'

// Les chaînes restent lisibles dans l’historique, les exports et les sauvegardes.
const clean=value=>value.trim().replace(/\s+/gu,' ')
const key=value=>value.toLocaleLowerCase('fr')
const lineCount=40
const labelCount=12

export function taskLabels(d={}){
 const result=new Map()
 for(const part of String(d.labels??'').split(/[,;\r\n]+/)){
  const label=clean(part)
  if(label&&!result.has(key(label)))result.set(key(label),label)
 }
 return [...result.values()]
}
function steps(d){
 return String(d.checklist??'').split(/\r\n?|\n/).map(clean).filter(Boolean).map(line=>{
  const marked=line.match(/^(?:- )?\[([ xX])\] *(.*)$/u)
  return marked?{done:marked[1]!==' ',text:marked[2]}:{done:false,text:line}
 })
}
const serialize=items=>items.map(({done,text})=>(done?'[x] ':'[ ] ')+text).join('\n')
export function taskProgress(d={}){
 const items=steps(d)
 return {done:items.filter(item=>item.done).length,total:items.length}
}
const registry=()=>S.data.view?.actionLabels??[]
export function paintTaskLabels(root){
 const colors=new Map(registry().map(({name,color})=>[key(name),hex(color)]))
 for(const el of root.querySelectorAll('.task-chip')){
  const name=el.dataset.chipLabel??el.textContent.trim()
  paintChip(el,name,colors.get(key(name)))
 }
}
function chip(name){
 return `<span class="task-chip" data-chip-label="${esc(name)}" data-label-tone="${tone(name)}">${esc(name)}</span>`
}
function progress(d){
 const {done,total}=taskProgress(d)
 const text=`${done} / ${total} ${total>1?l10n("étapes"):l10n("étape")}`
 return total?`<span class="task-steps-meter" data-complete="${done===total}">
  ${icon(done===total?'checked':'review')}${text}<progress aria-label="${trHtml("Étapes terminées")}" value="${done}" max="${total}"></progress>
 </span>`:''
}
export function taskBadges(d={}){
 const badges=taskLabels(d).map(chip).join('')
 const meter=progress(d)
 return badges||meter?`<div class="task-badges">${badges}${meter}</div>`:''
}
function chipButtons(labels,selected){
 return labels.map(label=>`<button type="button" class="task-chip" data-chip-label="${esc(label)}" data-label-tone="${tone(label)}"
  data-${selected?'remove':'pick'}-label="${esc(label)}" aria-label="${selected?l10n("Retirer"):l10n("Ajouter")} ${trHtml("l’étiquette")} ${esc(label)}">
  <span>${esc(label)}</span>${icon(selected?'close':'add')}</button>`).join('')
}
function catalog(actions){
 const known=new Map(registry().map(({name})=>[key(name),name]))
 for(const row of actions)for(const label of taskLabels(row.data)){
  if(!known.has(key(label)))known.set(key(label),label)
 }
 return known
}
function suggested(known,selected,query=''){
 const chosen=new Set(selected.map(key))
 const available=[...known.values()].filter(label=>!chosen.has(key(label))&&key(label).includes(key(clean(query))))
 return chipButtons(available.slice(0,6),false)
}
function stepRows(items){
 return items.map(({text,done},index)=>`<li class="task-step-row">
  <input type="checkbox" data-step-done aria-label="${trHtml("Étape")} ${index+1} ${trHtml("terminée")}" ${done?'checked':''}>
  <input type="text" data-step-text aria-label="${trHtml("Étape")} ${index+1}" maxlength="160" required value="${esc(text)}">
  <button type="button" data-remove-step aria-label="${trHtml("Supprimer l’étape")} ${index+1}">${icon('close')}</button>
 </li>`).join('')
}

export function taskFields(data={},actions=[]){
 const labels=taskLabels(data)
 const items=steps(data)
 return `<section class="task-details" data-task-fields aria-label="${trHtml("Précisions sur l’action")}">
  <label>${trHtml("Description")}
   <textarea name="description" rows="2" maxlength="2000" placeholder="${trHtml("Contexte, résultat attendu ou consigne…")}">${esc(data.description)}</textarea>
  </label>
  <div class="task-extra-heading">
   <label for="task-label-input">${trHtml("Étiquettes")}</label>
   <small id="task-label-help">${trHtml("Séparez les étiquettes par une virgule.")}</small>
  </div>
  <input type="hidden" name="labels" value="${esc(labels.join('\n'))}">
  <div class="task-chip-row" data-labels aria-live="polite">${chipButtons(labels,true)}</div>
  <div class="task-extra-entry">
   <input type="text" id="task-label-input" aria-describedby="task-label-help" placeholder="${trHtml("Ex. Sécurité, bâtiment A")}" autocomplete="off">
   <button type="button" data-add-label aria-label="${trHtml("Ajouter une étiquette")}">${icon('add')}<span>${trHtml("Ajouter")}</span></button>
  </div>
  <div class="task-chip-row" data-suggestions aria-label="${trHtml("Étiquettes de cet exercice")}">${suggested(catalog(actions),labels)}</div>
  <div class="task-extra-heading">
   <label for="task-step-input">${trHtml("Étapes")}</label>
   <span data-step-progress aria-live="polite">${progress(data)}</span>
  </div>
  <input type="hidden" name="checklist" value="${esc(serialize(items))}">
  <ol class="task-step-list">${stepRows(items)}</ol>
  <div class="task-extra-entry">
   <input type="text" id="task-step-input" placeholder="${trHtml("Ex. Demander un devis")}" maxlength="160" autocomplete="off">
   <button type="button" data-add-step aria-label="${trHtml("Ajouter une étape")}">${icon('add')}<span>${trHtml("Ajouter")}</span></button>
  </div>
 </section>`
}

export function bindTaskFields(dialog,actions=[]){
 const root=dialog.querySelector('[data-task-fields]')
 if(!root)return
 const get=selector=>root.querySelector(selector)
 const known=catalog(actions)
 const labels=get('[name=labels]'),entry=get('#task-label-input')
 let selected=taskLabels({labels:labels.value})
 // Le texte en cours fait déjà partie du formulaire si on clique sur Enregistrer.
 function syncLabels(){
  const pending=taskLabels({labels:entry.value}).map(label=>known.get(key(label))||label)
  const combined=taskLabels({labels:[...selected,...pending].join('\n')})
  const error=combined.length>labelCount?l10n("Limitez chaque action à 12 étiquettes."):
   combined.some(label=>[...label].length>40)?l10n("Limitez chaque étiquette à 40 caractères."):''
  entry.setCustomValidity(error)
  labels.value=combined.join('\n')
  get('[data-add-label]').disabled=!pending.length
  get('[data-suggestions]').innerHTML=selected.length<labelCount?suggested(known,selected,entry.value):''
  paintTaskLabels(root)
  return combined
 }
 function commitLabels(){
  const combined=syncLabels()
  if(!entry.reportValidity())return
  selected=combined
  entry.value=''
  get('[data-labels]').innerHTML=chipButtons(selected,true)
  syncLabels()
  entry.focus()
 }
 entry.oninput=syncLabels
 entry.onkeydown=e=>{
  if(!e.isComposing&&['Enter',',',';'].includes(e.key)){e.preventDefault();commitLabels()}
 }
 get('[data-add-label]').onclick=commitLabels
 get('[data-suggestions]').onclick=e=>{
  const button=e.target.closest('[data-pick-label]')
  if(button){entry.value=button.dataset.pickLabel;commitLabels()}
 }
 get('[data-labels]').onclick=e=>{
  const button=e.target.closest('[data-remove-label]')
  if(!button)return
  selected=selected.filter(label=>label!==button.dataset.removeLabel)
  get('[data-labels]').innerHTML=chipButtons(selected,true)
  syncLabels()
  entry.focus()
 }
 syncLabels()

 const list=get('.task-step-list'),step=get('#task-step-input'),checklist=get('[name=checklist]')
 function readRows(){
  return [...list.children].map(row=>{
   const field=row.querySelector('[data-step-text]')
   const text=clean(field.value)
   field.setCustomValidity(text?'':l10n("Nommez cette étape ou supprimez-la."))
   return {text,done:row.querySelector('[data-step-done]').checked}
  })
 }
 function syncSteps(){
  const items=readRows(),pending=clean(step.value)
  if(pending)items.push({text:pending,done:false})
  step.setCustomValidity(items.length>lineCount?l10n("Limitez chaque action à 40 étapes."):'')
  get('[data-add-step]').disabled=!pending
  checklist.value=serialize(items)
  get('[data-step-progress]').innerHTML=progress({checklist:checklist.value})
  return items
 }
 function addStep(){
  const items=syncSteps()
  if(!step.reportValidity()||!clean(step.value))return
  list.innerHTML=stepRows(items)
  step.value=''
  syncSteps()
  step.focus()
 }
 list.oninput=syncSteps
 list.onclick=e=>{
  const remove=e.target.closest('[data-remove-step]')
  if(!remove)return
  const index=[...list.children].indexOf(remove.closest('li'))
  const items=readRows()
  items.splice(index,1)
  list.innerHTML=stepRows(items)
  syncSteps()
  const next=list.children[index]?.querySelector('[data-step-text]')||step
  next.focus()
 }
 step.oninput=syncSteps
 step.onkeydown=e=>{
  if(!e.isComposing&&e.key==='Enter'){e.preventDefault();addStep()}
 }
 get('[data-add-step]').onclick=addStep
 syncSteps()
}

const palette=[
 [l10n("Sapin"),'#156354'],[l10n("Turquoise"),'#0d9488'],[l10n("Ciel"),'#a5d8ff'],[l10n("Bleu"),'#2563eb'],
 [l10n("Violet"),'#7845a5'],[l10n("Rose"),'#fcc4db'],[l10n("Framboise"),'#b42355'],[l10n("Corail"),'#f78f6c'],
 [l10n("Sable"),'#f3d09a'],[l10n("Citron"),'#f5e866'],[l10n("Pistache"),'#b8e3ae'],[l10n("Ardoise"),'#526379']
]
function usage({count,trashed}){
 if(!count)return l10n("Aucune action")
 const total=`${esc(count)} ${esc(unitLabel(count,"action"))}`
 if(!trashed)return total
 return trashed===count?total+(" "+l10n("dans la corbeille")):`${total} ${l10n("dont")} ${esc(trashed)} ${l10n("dans la corbeille")}`
}
function labelList(entries){
 return `<div class="label-manager-tools">
  <b>${entries.length} ${entries.length>1?trHtml("étiquettes"):trHtml("étiquette")}</b>
  <button type="button" class="button-confirm" data-label-create>${icon('add')}${trHtml("Nouvelle étiquette")}</button>
 </div>
 ${entries.length?`<ul class="label-manager-list">${entries.map(entry=>`<li>
   <div>${chip(entry.name)}<small>${usage(entry)}</small></div>
   <button type="button" data-label-edit="${esc(entry.name)}" aria-label="${trHtml("Modifier la couleur de")} ${esc(entry.name)}">
    ${icon('pencil')}<span>${trHtml("Couleur")}</span>
   </button>
   <button type="button" class="button-danger" data-label-delete="${esc(entry.name)}"
    aria-label="${trHtml("Supprimer l’étiquette")} ${esc(entry.name)}" title="${trHtml("Supprimer l’étiquette")}">${icon('trash')}</button>
  </li>`).join('')}</ul>`:
  `<p class="label-manager-empty">${trHtml("Créez une étiquette pour regrouper vos actions par bâtiment, sujet ou équipe.")}</p>`}`
}
function labelEditor(entry){
 return `<div class="label-preview">
  <div><b>${entry?l10n("Modifier la couleur"):l10n("Nouvelle étiquette")}</b>
   <small>${entry?usage(entry):l10n("Disponible lors de la saisie des actions")}</small>
  </div>
  <span class="task-chip" data-label-preview></span>
 </div>
 ${entry?'':`<label>${trHtml("Nom de l’étiquette")}
   <input required data-label-name autocomplete="off" placeholder="${trHtml("Ex. Bâtiment A")}" aria-describedby="label-hint">
   <small id="label-hint">${trHtml("40 caractères maximum, sans virgule ni point-virgule.")}</small>
  </label>`}
 <fieldset class="label-palette">
  <legend>${trHtml("Couleur de l’étiquette")}</legend>
  <div class="label-colors">
   ${palette.map(([title,color])=>`<button type="button" data-label-swatch="${color}"
    title="${esc(title)}" aria-label="${esc(title)} (${color})">${icon('checked')}</button>`).join('')}
  </div>
  <div class="label-personal">
   <button type="button" data-label-auto>${icon('checked')}${trHtml("Automatique")}</button>
   <div>
    <input type="color" data-label-picker aria-label="${trHtml("Choisir une couleur personnalisée")}">
    <input type="text" data-label-custom aria-label="${trHtml("Code couleur hexadécimal")}" placeholder="#rrggbb" autocomplete="off" spellcheck="false">
   </div>
  </div>
  <small>${trHtml("Le texte s’adapte à la couleur choisie pour rester lisible.")}</small>
 </fieldset>`
}
function bindLabelEditor(root,entry,entries){
 const find=selector=>root.querySelector(selector)
 const name=find('[data-label-name]'),preview=find('[data-label-preview]')
 const code=find('[data-label-custom]'),picker=find('[data-label-picker]'),auto=find('[data-label-auto]')
 const swatches=[...root.querySelectorAll('[data-label-swatch]')]
 function update(){
  const label=entry?.name||clean(name.value)
  if(name)name.setCustomValidity(!label?l10n("Saisissez un nom pour cette étiquette."):
   [...label].length>40?l10n("Limitez le nom à 40 caractères."):
   /[,;]/.test(label)?l10n("Choisissez un nom sans virgule ni point-virgule."):
   entries.some(item=>key(item.name)===key(label))?l10n("Cette étiquette existe déjà pour cet exercice."):'')
  const value=code.value.trim(),color=hex(value)
  code.setCustomValidity(value&&!color?l10n("Utilisez six chiffres hexadécimaux, par exemple #2563eb."):'')
  auto.setAttribute('aria-pressed',String(!value))
  for(const swatch of swatches)swatch.setAttribute('aria-pressed',String(swatch.dataset.labelSwatch===color))
  if(color&&color!==picker.value)picker.value=color
  preview.textContent=label||l10n("Aperçu")
  paintChip(preview,preview.textContent,color)
 }
 function change(color){
  code.value=color
  update()
 }
 auto.onclick=()=>change('')
 picker.oninput=()=>change(picker.value)
 code.oninput=update
 if(name)name.oninput=update
 for(const swatch of swatches){
  const color=swatch.dataset.labelSwatch
  swatch.style.setProperty('--swatch',color)
  swatch.style.setProperty('--swatch-ink',ink(color))
  swatch.onclick=()=>change(color)
 }
 picker.value=palette[0][1]
 change(hex(entry?.color))
 const current=swatches.find(el=>el.dataset.labelSwatch===code.value)
 const preferred=name||current||(code.value?code:auto)
 preferred.focus()
 return ()=>({name:entry?.name||clean(name.value),color:hex(code.value.trim())})
}
function labelDeletion(entry){
 return `<div class="label-preview">
  <div><b>${trHtml("Supprimer cette étiquette ?")}</b><small>${usage(entry)}</small></div>
  ${chip(entry.name)}
 </div>
 <p>${entry.count?
  `${l10n("L’étiquette sera retirée de")} ${entry.count===1?l10n("cette action"):'ces '+esc(entry.count)+' actions'}${l10n(". Les actions et leurs autres étiquettes seront conservées.")}`:
  l10n("Cette étiquette n’est associée à aucune action.")} ${trHtml("Elle disparaîtra des suggestions de cet exercice.")}</p>`
}

export function openTaskLabels(){
 if(!S.data.view?.exercise||!canEdit()||!enabled('action'))return
 const {id:destination,rev:exerciseRev}=S.data.view.exercise
 const entries=registry().map(entry=>({...entry})).sort((a,b)=>a.name.localeCompare(b.name,'fr',{numeric:true}))
 const title=l10n("Gérer les étiquettes")
 const section=html=>`<section class="label-manager" data-task-labels>
  <div class="label-scope">${icon('year')}${trHtml("Exercice")} ${esc(destination)}</div>${html}</section>`
 function list(focus){
  modal(title,section(labelList(entries)))
  const root=$('#dialog [data-task-labels]')
  paintTaskLabels(root)
  const create=root.querySelector('[data-label-create]')
  create.onclick=()=>edit('create')
  const rows=[...root.querySelectorAll('li')]
  rows.forEach((row,index)=>{
   row.querySelector('[data-label-edit]').onclick=()=>edit('color',entries[index])
   row.querySelector('[data-label-delete]').onclick=()=>edit('delete',entries[index])
  })
  const index=entries.indexOf(focus)
  const preferred=rows[index]?.querySelector('[data-label-edit]')||create
  preferred.focus()
 }
 function edit(mode,entry){
  const deleting=mode==='delete'
  let read
  modal(title,section(deleting?labelDeletion(entry):labelEditor(entry)),async()=>{
   if(S.id!==destination||S.data.view?.exercise.rev!==exerciseRev||!canEdit()||!enabled('action')){
    throw Error(l10n("L’exercice a changé. Rouvrez les étiquettes."))
   }
   const {name,color}=deleting?{name:entry.name,color:''}:read()
   root.inert=cancel.disabled=true
   try{
    await api('actionLabel',{mode,name,color,exerciseRev,destination,confirm:true,count:entry?.count??0})
    const message={create:l10n("Étiquette créée."),color:l10n("Couleur enregistrée."),delete:l10n("Étiquette supprimée.")}[mode]
    try{await S.load();notify(message)}
    catch{notify(message+(" "+l10n("Actualisez le tableau pour voir la modification.")))}
   }finally{root.inert=cancel.disabled=false}
  },deleting?l10n("Supprimer l’étiquette"):entry?l10n("Enregistrer la couleur"):l10n("Créer l’étiquette"))
  const root=$('#dialog [data-task-labels]'),submit=$('#dialog footer .primary'),cancel=$('#dialog footer [data-act="close"]')
  cancel.removeAttribute('data-act')
  cancel.dataset.labelCancel=''
  cancel.onclick=()=>list(entry)
  if(deleting){
   submit.dataset.labelConfirm=''
   submit.classList.replace('button-confirm','button-danger')
   paintTaskLabels(root)
   cancel.focus()
  }else{
   submit.dataset.labelSave=''
   read=bindLabelEditor(root,entry,entries)
  }
 }
 list()
}
