import {t as l10n, trHtml} from './i18n.js'
import {icon} from './ui.js'

// Les deux étapes utilisent la même visionneuse. Seul un changement de page
// redemande une image au lecteur local. Le zoom ne relance jamais l’OCR.
const steps=[.1,.15,.2,.25,.33,.4,.5,.67,.75,.9,1,1.25,1.5,1.75,2,2.5,3,4]
const tool=(id,label,picture,text='',extra='')=>
 `<button type="button" data-pdf="${id}" title="${label}" aria-label="${label}" ${extra}>${icon(picture)}${text?`<span>${text}</span>`:''}</button>`

export function pdfViewer(copy=false){
 return `<div class="pdf-viewer">
  <div class="pdf-tools" role="group" aria-label="${trHtml("Lecture du PDF")}">
   <div class="pdf-paging">
    ${tool('prev',l10n("Page précédente"),'previous','',copy?'data-copy-prev':'data-intake="prev"')}
    <label ${copy?'data-copy-label':''}><input aria-label="${trHtml("Page à afficher")}" data-pageno type="number" inputmode="numeric" min="1" value="1"> <span data-pdf-count></span></label>
    ${tool('next',l10n("Page suivante"),'next','',copy?'data-copy-next':'data-intake="next"')}
   </div>
   <div class="pdf-zoom">
    ${tool('out',l10n("Réduire le zoom"),'minus')}
    <button type="button" data-pdf="actual" title="${trHtml("Taille réelle (100 %)")}" aria-label="${trHtml("Revenir à 100 %")}"><span aria-live="polite" data-pdf-scale>—</span></button>
    ${tool('in',l10n("Augmenter le zoom"),'add')}
   </div>
   <div class="pdf-fit">
    ${tool('page',l10n("Afficher la page entière"),'pageFit',l10n("Page entière"))}
    ${tool('width',l10n("Ajuster à la largeur"),'pageWidth',l10n("Largeur"))}
   </div>
   ${tool('expand',l10n("Agrandir la zone de lecture"),'expand',l10n("Agrandir"),'aria-expanded="false"')}
  </div>
  <div class="pdf-stage${copy?' copy-large':''}" ${copy?'data-copy-preview':'data-sheet'} role="button" tabindex="0" aria-pressed="false" aria-label="${trHtml("Aperçu du PDF")}" aria-busy="true"></div>
  <div class="pdf-failure" hidden><strong role="status"></strong>
   <button type="button" data-pdf-retry>${icon('history')} ${trHtml("Réessayer cette page")}</button>
   <small>${trHtml("Vos autres choix sont conservés. Si le problème persiste, vérifiez le PDF d’origine.")}</small>
  </div>
 </div>`
}

export function mountPdfViewer(root,{count,render,onPage,onReady,settings={}}){
 const view=root.querySelector('.pdf-viewer'),dialog=view.closest('dialog')
 const get=s=>view.querySelector(s),btn=id=>get('[data-pdf="'+id+'"]')
 const stage=get('.pdf-stage'),input=get('[data-pageno]'),expand=btn('expand')
 const lifetime=new AbortController(),{signal}=lifetime
 const copy=stage.hasAttribute('data-copy-preview')
 let active=0,request,canvas,drag,zoom=1,wide=false
 settings.mode??=copy?'page':'width'
 input.max=count
 get('[data-pdf-count]').textContent='/ '+count
 const zoomTools=['out','in','actual','page','width']
 function layout(anchor){
  if(!canvas||!stage.clientWidth||!stage.clientHeight)return
  // 72 points PDF par pouce et 96 pixels CSS par pouce. La taille physique
  // ne dépend ni de la définition du canvas ni de la densité de l’écran.
  const width=Number(canvas.dataset.pdfWidth)*96/72
  const roomX=Math.max(1,stage.clientWidth-24),roomY=Math.max(1,stage.clientHeight-24)
  const fit=Math.min(roomX,roomY*canvas.width/canvas.height)
  zoom=settings.mode==='manual'?settings.zoom:(settings.mode==='width'?roomX:fit)/width
  canvas.style.width=Math.max(1,Math.floor(width*zoom))+'px'
  if(anchor){
   const rect=canvas.getBoundingClientRect()
   stage.scrollLeft+=rect.left+rect.width*anchor.x-anchor.clientX
   stage.scrollTop+=rect.top+rect.height*anchor.y-anchor.clientY
  }
  const scale=Math.round(zoom*100)+' %'
  if(get('[data-pdf-scale]').textContent!==scale)get('[data-pdf-scale]').textContent=scale
  btn('out').disabled=zoom<=steps[0]+.001
  btn('in').disabled=zoom>=steps.at(-1)-.001
  for(const mode of ['page','width'])btn(mode).setAttribute('aria-pressed',String(mode===settings.mode))
  const manual=settings.mode==='manual'
  stage.setAttribute('aria-pressed',String(manual))
  stage.title=manual?l10n("Cliquer pour revenir au cadrage initial ou faire glisser la page"):l10n("Cliquer pour agrandir ce détail")
  stage.setAttribute('aria-label',(l10n("Aperçu de la page")+" ")+active+(' '+l10n('sur')+' ')+count+'. '+stage.title)
 }
 function adjust(mode,value,event){
  if(!canvas)return
  let anchor
  if(mode==='manual'){
   const rect=canvas.getBoundingClientRect(),box=stage.getBoundingClientRect()
   const clientX=event?.clientX??box.left+box.width/2,clientY=event?.clientY??box.top+box.height/2
   anchor={clientX,clientY,x:(clientX-rect.left)/rect.width,y:(clientY-rect.top)/rect.height}
   settings.zoom=value
  }else{
   settings.fit=mode
   stage.scrollTo(0,0)
  }
  settings.mode=mode
  layout(anchor)
 }
 function toggle(event){
  if(settings.mode==='manual')adjust(settings.fit)
  else adjust('manual',Math.min(4,Math.max(1.5,zoom*2)),event)
 }
 function resize(open){
  wide=open
  view.classList.toggle('pdf-expanded',wide)
  expand.setAttribute('aria-expanded',String(wide))
  expand.title=wide?l10n("Revenir à la vérification (Échap)"):l10n("Agrandir la zone de lecture")
  expand.setAttribute('aria-label',expand.title)
  expand.innerHTML=wide?icon('collapse')+`<span>${trHtml("Retour")}</span>`:icon('expand')+`<span>${trHtml("Agrandir")}</span>`
  expand.focus({preventScroll:true})
  if(!wide)root.querySelector('[data-copy-page][aria-current=true]')?.scrollIntoView({block:'nearest',inline:'nearest'})
  layout()
 }
 function release(){
  if(canvas)canvas.width=canvas.height=0
  canvas=null
 }
 async function show(n){
  if(signal.aborted||root.inert||!Number.isInteger(n)||n<1||n>count)return
  request?.abort()
  const pending=request=new AbortController()
  const failure=get('.pdf-failure')
  failure.hidden=true
  stage.hidden=false
  active=n
  input.value=n
  btn('prev').disabled=n===1
  btn('next').disabled=n===count
  drag=null
  release()
  stage.textContent=l10n("Préparation de la page…")
  stage.setAttribute('aria-busy','true')
  stage.setAttribute('aria-label',(l10n("Chargement de la page")+" ")+n)
  for(const id of zoomTools)btn(id).disabled=true
  onPage(n)
  try{
   const next=await render(n,pending.signal)
   if(pending.signal.aborted){next.width=next.height=0;return}
   canvas=next
   canvas.setAttribute('aria-label',(l10n("Aperçu de la page")+" ")+n)
   stage.replaceChildren(canvas)
   for(const id of zoomTools)btn(id).disabled=false
   layout()
   stage.scrollTo(0,0)
  }catch{
   if(pending.signal.aborted)return
   release()
   for(const id of zoomTools)btn(id).disabled=true
   get('[data-pdf-scale]').textContent='—'
   stage.hidden=true
   failure.hidden=false
   failure.querySelector('strong').textContent=(l10n("Impossible d’afficher la page")+" ")+n+'.'
  }
  stage.setAttribute('aria-busy','false')
  if(canvas)onReady?.(n)
 }
 function go(){
  const n=Number(input.value)
  input.value=active
  if(n!==active)show(n)
 }
 settings.fit??=settings.mode
 get('[data-pdf-retry]').onclick=()=>show(active)
 input.onchange=go
 view.onkeydown=e=>{
  if(e.ctrlKey||e.altKey||e.metaKey)return
  if(e.target===input){
   if(e.key==='Enter'){e.preventDefault();go();input.select()}
   return
  }
  const action={'+':'in','=':'in','-':'out','0':'actual',PageUp:'prev',PageDown:'next'}[e.key]
  if(action){e.preventDefault();btn(action).click()}
  else if(e.target===stage&&(e.key==='Enter'||e.key===' ')){e.preventDefault();toggle()}
 }
 view.querySelector('.pdf-tools').onclick=e=>{
  const id=e.target.closest('button')?.dataset.pdf
  if(id==='prev'||id==='next')show(active+(id==='next'?1:-1))
  if(id==='page'||id==='width')adjust(id)
  if(id==='actual')adjust('manual',1)
  if(id==='in')adjust('manual',steps.find(s=>s>zoom+.001))
  if(id==='out')adjust('manual',steps.findLast(s=>s<zoom-.001))
  if(id==='expand')resize(!wide)
 }
 dialog.addEventListener('cancel',e=>{if(wide){e.preventDefault();resize(false)}},{signal})
 // Le tactile utilise le défilement natif. À la souris, distinguer déplacement et clic.
 stage.onpointerdown=e=>{
  if(e.target!==canvas||e.button!==0||e.pointerType!=='mouse')return
  drag={id:e.pointerId,x:e.clientX,y:e.clientY,left:stage.scrollLeft,top:stage.scrollTop}
 }
 stage.onpointermove=e=>{
  if(drag?.id!==e.pointerId||!(e.buttons&1))return
  const dx=e.clientX-drag.x,dy=e.clientY-drag.y
  if(!drag.moved){
   if(Math.hypot(dx,dy)<4)return
   drag.moved=true
   stage.setPointerCapture(e.pointerId)
   stage.classList.add('pdf-moving')
  }
  stage.scrollTo(drag.left-dx,drag.top-dy)
 }
 stage.onlostpointercapture=()=>stage.classList.remove('pdf-moving')
 stage.onpointercancel=()=>{drag=null}
 stage.onclick=e=>{if(e.target===canvas&&!drag?.moved)toggle(e);drag=null}
 const observer=new ResizeObserver(()=>layout())
 observer.observe(stage)
 return {show,abort(){
  lifetime.abort()
  request?.abort()
  observer.disconnect()
  release()
 }}
}
