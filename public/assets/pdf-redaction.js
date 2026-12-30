import {t as l10n, trHtml, formatText} from './i18n.js'
import {icon} from './ui.js'
import {maskPixels} from './collective-pdf.js'
import {maskEditor} from './pdf-mask-editor.js'

// Les rectangles sont relatifs à la page affichée. Seule la page courante
// garde en mémoire un canevas de travail pour l'annulation.
export function maskTool(root,{signal,masks,pending,remaining,onChange,onMode,onFalsePositive,onFrames,onRemove}){
 const viewer=root.querySelector('.pdf-viewer'),stage=viewer.querySelector('.pdf-stage')
 const bar=document.createElement('div')
 bar.className='pdf-masks'
 bar.hidden=true
 bar.innerHTML=`<button type="button" data-mask-start aria-pressed="false">${icon('mask')}<span>${trHtml('Masquer une zone')}</span></button>
  <span data-mask-hint role="status"></span>
  <button type="button" data-mask-adjust hidden>${icon('pencil')}${trHtml('Ajuster')}</button>
  <button type="button" data-mask-undo hidden>${icon('undo')}${trHtml('Annuler le dernier masque')}</button>
  <div class="mask-adjustments" hidden>
   <div class="mask-nav">
    <button type="button" data-mask-prev aria-label="${trHtml('Zone précédente')}">${icon('previous')}</button>
    <span data-mask-count aria-live="polite"></span>
    <button type="button" data-mask-next aria-label="${trHtml('Zone suivante')}">${icon('next')}</button>
    <button type="button" data-mask-delete title="${trHtml('Retirer la zone sélectionnée')}" aria-label="${trHtml('Retirer la zone sélectionnée')}">${icon('trash')}</button>
   </div>
   <button type="button" data-mask-cancel></button>
   <button type="button" data-mask-manual hidden>${trHtml('Masquer moi-même')}</button>
   <button type="button" data-mask-false class="button-warm" hidden title="${trHtml('Vérifier cette page sans appliquer les masques')}">${icon('flag')}${trHtml('Faux positif')}</button>
   <button type="button" data-mask-apply class="button-confirm"></button>
  </div>`
 viewer.append(bar)
 const start=bar.querySelector('[data-mask-start]'),hint=bar.querySelector('[data-mask-hint]'),undo=bar.querySelector('[data-mask-undo]')
 const get=key=>bar.querySelector('[data-mask-'+key+']')
 const adjust=get('adjust'),controls=bar.querySelector('.mask-adjustments')
 let editor,working,hints,selected=0,requiresMask=false,cited=false,allowRemove=false
 let applied=[]
 let page,canvas,backup,outline,editing=false,origin,point,pointer,pressed,drawClick=false
 const zones=()=>masks.get(page)||[]
 function update(){
  const n=zones().length
  start.setAttribute('aria-pressed',String(editing))
  start.querySelector('span').textContent=editing?l10n('Annuler le tracé'):working?l10n('Ajouter'):n?l10n('Masquer une autre zone'):l10n('Masquer une zone')
  hint.textContent=editing?(origin?l10n('Indiquez le coin opposé.'):l10n('Tracez un rectangle ou touchez deux coins opposés. Laissez une marge autour du texte.')):
   n?(n===1?l10n('1 zone masquée sur cette page.'):formatText('{count} zones masquées sur cette page.',{count:n})):l10n('Cachez un nom, une adresse ou une signature.')
  hint.hidden=!!working&&!editing
  undo.hidden=editing||!!working||!n
  adjust.hidden=editing||!!working||(!n&&!hints?.length)
  adjust.lastChild.textContent=n?l10n('Ajuster'):l10n('Revoir les suggestions')
  controls.hidden=editing||!working
  bar.classList.toggle('has-frames',!!working&&!editing)
  if(working){
   const count=working.length
   get('count').textContent=(selected+1)+' / '+count
   get('prev').disabled=get('next').disabled=count<2
   get('apply').textContent=count===1?l10n('Appliquer le masque'):formatText('Appliquer les {count} masques',{count})
   get('cancel').textContent=n?l10n('Annuler'):allowRemove?l10n('Retirer cette page'):requiresMask&&!cited?l10n('Laisser écartée'):l10n('Ignorer')
   get('cancel').classList.toggle('remove-page',allowRemove&&!n)
   get('manual').hidden=!requiresMask||!!n
   get('false').hidden=requiresMask||(!!n&&!remaining.has(page))||!hints?.length||!onFalsePositive
   get('false').title=n?l10n('Garder les masques déjà appliqués et vérifier la nouvelle alerte'):l10n('Vérifier cette page sans appliquer les masques')
  }
 }
 function mode(value,focus=false){
  editing=value
  origin=point=pointer=pressed=null
  stage.classList.toggle('is-masking',editing)
  if(editing){
   stage.setAttribute('aria-description',l10n('Flèches pour déplacer le curseur, Maj pour accélérer, Entrée pour chaque coin et Échap pour annuler.'))
  }else stage.removeAttribute('aria-description')
  if(outline)outline.hidden=true
  update()
  onMode(editing||!!working)
  if(focus)(editing?stage:start).focus({preventScroll:true})
 }
 function clear(){
  editor?.dispose()
  editor=working=hints=null
  applied=[]
  if(editing)mode(false)
  bar.hidden=true
  if(backup)backup.width=backup.height=0
  backup=canvas=outline=null
 }
 function paint(list){
  if(!backup&&list.length){
   backup=document.createElement('canvas')
   backup.width=canvas.width;backup.height=canvas.height
   backup.getContext('2d').drawImage(canvas,0,0)
  }
  if(backup)canvas.getContext('2d').drawImage(backup,0,0)
  maskPixels(canvas,list)
 }
 function ready(n,proposals=[],options={}){
  page=n
  hints=proposals
  requiresMask=options.requiresMask
  cited=options.cited
  allowRemove=options.allowRemove
  canvas=stage.querySelector('canvas')
  const sheet=document.createElement('div')
  sheet.className='pdf-mask-page'
  canvas.replaceWith(sheet)
  outline=document.createElement('span')
  outline.className='pdf-mask-outline'
  outline.hidden=true
  sheet.append(canvas,outline)
  paint(zones())
  bar.hidden=false
  // Après lecture de la copie, les masques validés restent noirs. Seules
  // les nouvelles propositions sont orange. Les anciens brouillons ont
  // déjà les masques appliqués en tête de la liste de cadres.
  if(remaining.has(n))hints=hints.filter(([x,y,u,v])=>
   !zones().some(([l,t,r,b])=>l<=x&&t<=y&&r>=u&&b>=v))
  if(!pending.has(n)&&hints.length)pending.set(n,[...zones(),...hints])
  if(pending.get(n)?.length)openEditor(pending.get(n))
  else update()
 }
 function openEditor(list){
  if(!list.length||editing||working)return
  const prefix=zones()
  applied=remaining.has(page)&&list.length>prefix.length&&
   prefix.every((zone,i)=>zone.every((v,k)=>list[i][k]===v))?prefix:[]
  working=list.slice(applied.length).map(box=>box.slice())
  const remember=()=>{if(working)pending.set(page,[...applied,...working])}
  paint(applied)
  editor=maskEditor(outline.parentElement,working,i=>{
   if(i<0){closeEditor(!applied.length&&zones().length>0);return}
   remember()
   selected=i
   update()
  },()=>{remember();onFrames?.()})
  mode(false)
  const active=editor
  requestAnimationFrame(()=>{if(active===editor&&!signal.aborted)active.focus()})
 }
 function closeEditor(apply=false){
  if(!working)return
  const list=[...applied,...working]
  applied=[]
  editor.dispose()
  editor=working=null
  pending.set(page,[])
  if(apply)commit(list)
  else{paint(zones());mode(false,true)}
 }
 adjust.onclick=()=>openEditor(zones().length?zones():hints)
 get('prev').onclick=()=>editor.step(-1)
 get('next').onclick=()=>editor.step(1)
 get('delete').onclick=()=>editor.remove()
 get('cancel').onclick=()=>{
  const remove=allowRemove&&!zones().length
  closeEditor()
  if(remove)onRemove()
 }
 get('manual').onclick=()=>{
  closeEditor()
  mode(true,true)
 }
 get('false').onclick=()=>{
  if(!working||editing||get('false').hidden)return
  const previous=[...applied,...working],n=page
  if(viewer.classList.contains('pdf-expanded'))viewer.querySelector('[data-pdf=expand]').click()
  closeEditor()
  onFalsePositive(()=>{
   if(page!==n||signal.aborted)return
   openEditor(previous)
   get('false').focus({preventScroll:true})
  })
 }
 get('apply').onclick=()=>{
  if(viewer.classList.contains('pdf-expanded'))viewer.querySelector('[data-pdf=expand]').click()
  closeEditor(true)
 }
 function commit(list){
  paint(list)
  if(list.length)masks.set(page,list)
  else masks.delete(page)
  mode(false,true)
  onChange(page)
 }
 start.onclick=()=>mode(!editing,true)
 undo.onclick=()=>{if(!editing&&zones().length)commit(zones().slice(0,-1))}
 const clamp=n=>Math.max(0,Math.min(1,n))
 function coords(x,y){
  const r=canvas.getBoundingClientRect()
  return [clamp((x-r.left)/r.width),clamp((y-r.top)/r.height)]
 }
 function bounds(){
  const [x,y]=origin||point,[u,v]=point
  return [Math.min(x,u),Math.min(y,v),Math.max(x,u),Math.max(y,v)]
 }
 function preview(){
  const [x,y,u,v]=bounds()
  Object.assign(outline.style,{left:x*100+'%',top:y*100+'%',width:(u-x)*100+'%',height:(v-y)*100+'%'})
  outline.hidden=false
 }
 function finish(){
  const zone=bounds(),r=canvas.getBoundingClientRect()
  if((zone[2]-zone[0])*r.width<3||(zone[3]-zone[1])*r.height<3){
   hint.textContent=l10n('Choisissez le coin opposé pour couvrir toute la zone.')
   return
  }
  if(working){editor.add(zone);mode(false,true)}
  else commit([...zones(),zone])
 }
 // Intercepter le geste uniquement pendant le tracé. En lecture, le zoom et
 // le déplacement gardent leurs interactions habituelles.
 function listen(type,handler){
  stage.addEventListener(type,e=>{
   if(!editing)return
   e.stopImmediatePropagation()
   handler(e)
  },{capture:true,signal})
 }
 stage.addEventListener('pointerdown',()=>{drawClick=false},{capture:true,signal})
 listen('pointerdown',e=>{
  if(e.target!==canvas||e.button!==0||!e.isPrimary||pointer!==null)return
  e.preventDefault()
  canvas.setPointerCapture(e.pointerId)
  pointer=e.pointerId
  pressed=!!origin
  point=coords(e.clientX,e.clientY)
  origin??=point
  preview()
  update()
 })
 listen('pointermove',e=>{
  if(!origin||pointer!==null&&pointer!==e.pointerId||!e.isPrimary)return
  point=coords(e.clientX,e.clientY)
  preview()
 })
 listen('pointerup',e=>{
  if(e.pointerId!==pointer)return
  drawClick=true
  pointer=null
  point=coords(e.clientX,e.clientY)
  preview()
  if(pressed||point[0]!==origin[0]||point[1]!==origin[1])finish()
 })
 const cancel=e=>{
  if(e.pointerId===pointer)mode(false,true)
 }
 listen('pointercancel',cancel)
 listen('lostpointercapture',cancel)
 listen('click',e=>e.preventDefault())
 // Un clic peut suivre la fin du tracé alors que l'outil est déjà fermé.
 stage.addEventListener('click',e=>{
  if(drawClick){drawClick=false;e.stopImmediatePropagation()}
 },{capture:true,signal})
 listen('keydown',e=>{
  const delta={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]}[e.key]
  if(!delta&&!['Enter',' '].includes(e.key))return
  e.preventDefault()
  const b=stage.getBoundingClientRect(),r=canvas.getBoundingClientRect()
  point??=coords(b.left+b.width/2,b.top+b.height/2)
  if(delta){
   const step=e.shiftKey?20:2
   point=[clamp(point[0]+delta[0]*step/r.width),clamp(point[1]+delta[1]*step/r.height)]
   preview()
   outline.scrollIntoView({block:'nearest',inline:'nearest'})
  }else if(!origin){origin=point;preview();update()}
  else finish()
 })
 viewer.closest('dialog').addEventListener('cancel',e=>{
  if(editing){e.preventDefault();e.stopImmediatePropagation();mode(false,true)}
  else if(working&&!viewer.classList.contains('pdf-expanded')){e.preventDefault();e.stopImmediatePropagation();closeEditor()}
 },{capture:true,signal})
 signal.addEventListener('abort',clear,{once:true})
 return {ready,clear,get editing(){return editing||!!working},get adjusting(){return !!working},get adding(){return !!applied.length}}
}
