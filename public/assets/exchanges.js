import {$,state as S,api,rows,esc,icon,modal,notify,canEdit,choices,enabled,button} from './ui.js'
import {mount,control,block,answerInput,checked,history,pdfTags} from './exchange-ui.js'
import {guideBand} from './section-art.js'
const defaults=()=>({tab:'all',search:'',year:''})
let filters=defaults(),scope='',last='',request=0
function counter(count){
 if(!S.data.user?.edit||!Number.isInteger(count))return
 S.data.syndicPending=count
 const link=$('#nav [href="#syndic"]')
 if(!link)return
 link.querySelector('.sx-badge')?.remove()
 if(!count)return
 const badge=document.createElement('b')
 badge.className='sx-badge'
 badge.textContent=count
 badge.title=count+(count>1?' réponses à relire':' réponse à relire')
 badge.setAttribute('aria-label',badge.title)
 link.append(badge)
}
const topics=()=>[...S.data.view.initial.items,...rows('question').map(r=>({...r.data,id:r.id}))]
function links(data){
 const map=new Map(data.rows.map(row=>[row.topic,row]))
 return topics().map(q=>{
  const sent=map.get(q.id)
  const base={topic:q.id,exercise:S.id,title:q.title||'',question:q.question||'',status:'draft',rev:0}
  if(!sent)return base
  if(sent.status==='withdrawn')return {...sent,...base,status:'withdrawn',changed:sent.changed,rev:sent.rev,answer:null}
  return sent
 })
}
const canExchange=()=>S.data.user.edit&&S.data.view?.exercise.state!=='Archivé'
const editable=year=>S.id===year&&canExchange()&&!S.locked
function guard(year){
 if(!editable(year))throw Error('Exercice modifié ou en lecture seule. Actualisez le dossier.')
}
function actions(row){
 if(!canExchange())return ''
 if(['draft','withdrawn'].includes(row.status))return control('open','Préparer l’envoi','button-confirm','syndic')
 const buttons=[]
 if(row.status==='answered'||row.status==='closed'){
  if(canEdit()&&row.answer&&S.data.view.fields[row.topic+':answer']?.value!==row.answer)buttons.push(control('review','Reprendre dans la revue'))
  if(row.status==='answered')buttons.push(control('reopen','Demander un complément','button-warm'),control('close','Clôturer','button-confirm'))
 }
 if(rows('document').length||row.attachments?.length)buttons.push(control('attachments','Modifier les pièces','','document'))
 buttons.push(control('withdraw','Retirer l’accès','button-danger'))
 return buttons.join('')
}
async function reload(year){
 if(S.page==='syndic'&&year===S.id)await fetchList()
}
function referencePicker(form,attachments){
 const picker=form.querySelector('.sx-reference-picker')
 if(!picker)return ()=>[]
 const docs=new Map(rows('document').map(({id,data})=>[data.file,{document:id,title:data.title}]))
 for(const ref of attachments){
  if(!docs.has(ref.file))docs.set(ref.file,{document:ref.document,title:ref.title+' · version jointe'})
 }
 for(const file of Object.keys(S.data.view.library?.restricted||{}))docs.delete(file)
 const list=picker.querySelector('.sx-reference-list'),add=picker.querySelector('[data-sx-add]')
 const options=[['','Sélectionner un PDF'],...[...docs].map(([file,doc])=>[file,doc.title])]
 function append(ref={}){
  const item=document.createElement('div')
  item.className='sx-reference-entry'
  item.innerHTML=`<label>Document PDF<select required>${choices(options,ref.file)}</select></label>
    <label>Page<input type="number" min="1" max="100000" required value="${esc(ref.page??1)}"></label>
    <button type="button" class="button-danger">Retirer</button>`
  item.querySelector('button').onclick=()=>{
   item.remove();add.disabled=false;add.focus()
  }
  list.append(item)
  add.disabled=list.children.length>=25
  return item
 }
 for(const ref of attachments)if(docs.has(ref.file))append(ref)
 add.onclick=()=>append().querySelector('select').focus()
 return ()=>[...list.children].map(item=>{
  const file=item.querySelector('select').value
  return {document:docs.get(file).document,file,page:Number(item.querySelector('input').value)}
 })
}
function action(op,row){
 const {exercise:year,topic,rev}=row
 if(!editable(year)){notify('Exercice modifié ou en lecture seule.');return}
 if(op==='review'){
  if(!canEdit())return
  const field=topic+':answer'
  const existing=S.data.view.fields[field]
  if(!existing)return
  modal('Reprendre dans la revue',`<div class="sx-form">
   ${block(row.title,row.question)}
   ${existing.value?block('Réponse actuellement enregistrée',existing.value):''}
   ${answerInput('value','Réponse à enregistrer dans la revue',row.answer)}
   <p class="caption">Ce texte remplacera la réponse du dossier de travail. L’exercice repassera en brouillon. Une publication ultérieure pourra le rendre visible aux copropriétaires. L’échange d’origine sera conservé.</p>
  </div>`,async data=>{
   guard(year)
   const {rows}=await api('syndicList')
   guard(year)
   if(!rows.some(r=>r.id===row.id&&r.rev===rev))throw Error('Échange modifié. Actualisez avant de reprendre cette réponse.')
   await api('save',{field,value:checked(data.value),rev:existing.rev})
   await S.load(year)
   notify('Réponse enregistrée dans le brouillon. La publication reste inchangée.')
  },'Enregistrer dans le brouillon')
  return
 }
 const send=op==='open'||op==='reopen'
 const attach=(send||op==='attachments')&&(rows('document').length>0||row.attachments?.length>0)
 const attachments=attach?`<fieldset class="sx-reference-picker"><legend>Références PDF</legend>
  <p class="caption">Le tag ouvre la page choisie. Le syndic pourra consulter le PDF entier. Vérifiez le contenu avant de le joindre.</p>
  <div class="sx-reference-list"></div><button type="button" data-sx-add>${icon('add')} Ajouter une référence PDF</button>
 </fieldset>`:''
 const confirm={
  open:['Préparer la question','Transmettre au syndic','Question transmise.'],
  reopen:['Demander un complément','Demander le complément','Complément demandé.'],
  close:['Clôturer cet échange','Clôturer','Échange clôturé.'],
  withdraw:['Retirer l’accès du syndic','Retirer l’accès','Accès retiré.'],
  attachments:['Modifier les pièces transmises','Enregistrer les pièces','Pièces mises à jour.']
 }[op]
 if(!confirm)return
 const intro=op==='reopen'?'Précisez le complément souhaité. Le syndic pourra compléter sa réponse précédente.':
 'Vérifiez le titre et la question avant de les transmettre aux comptes Syndic de la résidence.'
 const form=send?`<p>${intro}</p>
  <label>Titre visible par le syndic<input name="title" maxlength="240" required value="${esc(row.title)}"></label>
  ${answerInput('question','Question visible par le syndic',row.question)}`:
  block(row.title,row.question)+(op==='attachments'?'':`<p>${op==='close'?'La réponse restera consultable par le syndic et le conseil. La revue et la publication resteront inchangées.':'Le syndic ne pourra plus consulter cet échange ni y répondre. Le conseil conservera l’historique des réponses.'}</p>`)
 let selected
 modal(confirm[0],`<div class="sx-form"><small>Exercice ${esc(year)}</small>${form}${attachments}</div>`,async data=>{
  guard(year)
  const payload={op,topic,rev}
  if(send)Object.assign(payload,{title:checked(data.title,240),question:checked(data.question)})
  if(attach||op==='attachments')payload.attachments=selected()
  await api('syndicManage',payload)
  filters=defaults()
  await reload(year)
  notify(confirm[2])
 },confirm[1])
 selected=referencePicker($('#dialog form'),row.attachments||[])
 if(op==='withdraw')$('#dialog footer .primary').classList.add('button-danger')
}
function introduction(items){
 const count=status=>items.filter(row=>row.status===status).length
 const answers=count('answered'),drafts=count('draft'),pending=count('open')
 const edit=canEdit()
 let title='Préparer votre première question'
 let help='Écrivez votre question et vérifiez les pièces à joindre. Le syndic ne voit que les échanges que vous lui transmettez.'
 if(!canExchange()){
  title=items.length?'Consulter les échanges archivés':'Aucune question sur cet exercice'
  help='Cet exercice est archivé. Le Conseil peut consulter les échanges en lecture seule.'
 }else if(!edit&&!items.length){
  title='Aucune question sur cet exercice'
  help='Repassez en brouillon pour préparer une nouvelle question.'
 }else if(answers){
  title=answers+(answers===1?' réponse à relire':' réponses à relire')
  help='Relisez les réponses du syndic avant de les reprendre dans la revue des comptes. Vous pouvez aussi demander un complément.'
 }else if(drafts){
  title=drafts+(drafts===1?' question à préparer':' questions à préparer')
  help='Choisissez « Préparer l’envoi » pour vérifier le texte et les PDF. Le syndic y aura accès après votre confirmation.'
 }else if(pending){
  title=pending+(pending===1?' question en attente':' questions en attente')
  help='Les réponses du syndic apparaîtront ici. Le Conseil pourra les relire avant toute publication.'
 }else if(items.length){
  title='Aucun échange en attente'
  help='Retrouvez les échanges clôturés ou retirés et l’historique des réponses du syndic.'
 }
 const actions=(edit?button('form:question','Créer une question','add','guide-primary'):'')+
  button('refreshSyndic','Actualiser','refresh')+
  (enabled('question')?`<a href="#question">Voir les analyses ${icon('arrow')}</a>`:'')
 return guideBand('syndic',title,help,actions)
}
function firstSteps(){
 const steps=[
  ['pencil','Préparer','Enregistrez la question dans l’espace du Conseil.'],
  ['mail','Transmettre','Relisez le texte et chaque PDF en entier avant l’envoi.'],
  ['review','Relire la réponse','Demandez une précision ou clôturez l’échange.']
 ]
 return `<div class="pat-steps">${steps.map(([glyph,label,hint])=>
  `<div><span class="fin-icon">${icon(glyph)}</span><div><h3>${label}</h3><small>${hint}</small></div></div>`).join('')}</div>`
}
async function fetchList(quiet=false){
 const root=$('#sx-council'),year=S.id
 if(!root||!S.data.user.edit)return
 const current=++request
 try{
  const data=await api('syndicList')
  if(current!==request||!root.isConnected||S.id!==year)return
  counter(canExchange()?data.rows.filter(r=>r.status==='answered').length:0)
  const token=JSON.stringify(data.rows.map(r=>[r.id,r.rev,r.attachments]))
  if(quiet&&last===token&&root.getAttribute('aria-busy')==='false')return
  last=token
  const order={answered:0,open:1,draft:2,withdrawn:3,closed:4}
  const items=links(data).sort((a,b)=>order[a.status]-order[b.status])
  const saved=S.savedSyndicQuestion
  delete S.savedSyndicQuestion
  const newlyCreated=saved?.year===year?items.find(row=>row.topic===saved.id):null
  if(newlyCreated)filters=defaults()
  const refreshing=root.querySelector('[data-act="refreshSyndic"]')===document.activeElement
  root.innerHTML=introduction(items)+(items.length?'<div class="sx-content"></div>':canEdit()?firstSteps():'')
  if(items.length)mount(root.querySelector('.sx-content'),items,filters,true,actions,action)
  root.setAttribute('aria-busy','false')
  if(newlyCreated){
   root.querySelector(`[data-sx-index="${items.indexOf(newlyCreated)}"] [data-sx=open]`)?.focus()
   notify('Question enregistrée. Elle n’a pas encore été transmise au syndic.')
  }else if(refreshing)root.querySelector('[data-act="refreshSyndic"]').focus({preventScroll:true})
 }catch(e){
  if(current!==request||!root.isConnected||S.id!==year)return
  last=''
  root.setAttribute('aria-busy','false')
  root.innerHTML=`<p class="warn" role="alert">Les échanges sont indisponibles pour le moment.</p>${button('refreshSyndic','Réessayer','refresh')}`
 }
}
function inbox(){
 if(!S.data.user.edit)return ''
 if(scope!==S.id){
  filters=defaults()
  scope=S.id
 }
 queueMicrotask(()=>fetchList())
 return '<div class="fin-page pat-page" id="sx-council" aria-busy="true">Chargement des échanges…</div>'
}
export function initExchanges(){
 S.updateSyndicCount=counter
 S.screens.syndic=inbox
 S.handlers.refreshSyndic=()=>fetchList()
 S.handlers.contactSyndic=async index=>{
  const year=S.id,source=S.page
  if(!['question','review'].includes(source)||!enabled(source)||!enabled('syndic'))return
  guard(year)
  const data=await api('syndicList')
  guard(year)
  const row=links(data)[Number(index)]
  if(!row||S.page!==source||!enabled(source)||!enabled('syndic'))return
  if(['draft','withdrawn'].includes(row.status))return action('open',row)
  modal('Échange avec le syndic',block(row.title,row.question)+(row.answer?block('Réponse du syndic',row.answer,'sx-answered'):'<p>En attente de réponse.</p>')+
   pdfTags(row,true)+history(row)+'<button type="button" data-act="goSyndic">Ouvrir les échanges</button>')
 }
 S.handlers.goSyndic=()=>{$('#dialog').close();location.hash='syndic'}
 setInterval(()=>{
  if(S.page==='syndic'&&!S.locked&&!document.hidden&&!$('#dialog').open&&!document.activeElement?.matches('input,textarea,select'))fetchList(true)
 },30000)
}
