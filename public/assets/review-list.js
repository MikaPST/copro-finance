import {state as S,rows,canEdit,esc,icon,modal} from './ui.js'
import {listReviews} from './review-draft.js'
import {fingerprint} from './document-reader.js'
import {analyzeFiles,copyStored} from './document-intake.js'

const dateFormat=new Intl.DateTimeFormat('fr-FR',{dateStyle:'short',timeZone:'Europe/Paris'})
const timeFormat=new Intl.DateTimeFormat('fr-FR',{timeStyle:'short',timeZone:'Europe/Paris'})
const heading=`<h2>${icon('history')}Importations en cours</h2>`
const stored=source=>rows('document').find(d=>d.data.file===source)

function row(entry,index){
 const {info,updated,source}=entry
 const date=new Date(updated*1000)
 const title=source&&stored(source)?.data.title
 const name=info?.name||(title?title+'.pdf':'Relecture à identifier')
 const pageLabel=info?`Page ${info.page} sur ${info.count}`:''
 const progress=info?`<div class="review-list-progress">
   <div><b>${pageLabel}</b><span>${info.checked} vérifiée${info.checked>1?'s':''} · ${info.removed} écartée${info.removed>1?'s':''}</span></div>
   <progress value="${info.checked+info.removed}" max="${info.count}" aria-label="Pages vérifiées ou écartées" aria-valuetext="${info.checked+info.removed} sur ${info.count}"></progress>
  </div>`:source?'<small>Reprenez cette version interne pour retrouver votre progression.</small>':
   '<small>Le nom et la progression apparaîtront après la reprise avec le PDF d’origine.</small>'
 return `<li data-review-entry>
  <div class="review-name"><span>${icon('contract')}</span>
   <div><bdi>${esc(name)}</bdi><small>${source?'Bibliothèque · ':''}Modifié le <time datetime="${date.toISOString()}">${dateFormat.format(date)} à ${timeFormat.format(date)}</time></small></div>
  </div>
  ${progress}
  <button type="button" class="button-confirm" data-review-resume="${index}" aria-haspopup="dialog" aria-label="Reprendre ${esc(name)} · ${pageLabel||dateFormat.format(date)}">Reprendre ${icon('arrow')}</button>
  <p data-review-error role="alert" hidden></p>
 </li>`
}

function panelContent(entries){
 const local=entries.some(e=>!e.source)
 return `<div class="review-head">${heading}<span>${entries.length}</span>
   <small>${icon('lock')}Visible uniquement par vous</small>
  </div>
  <p>${local?'Pour reprendre, sélectionnez le PDF d’origine sur votre appareil. ':''}Votre relecture reste disponible 30 jours après la dernière sauvegarde.</p>
  <ul>${entries.slice(0,3).map(row).join('')}</ul>
  ${entries.length>3?`<details><summary>Autres relectures (${entries.length-3})</summary>
    <ul>${entries.slice(3).map((entry,i)=>row(entry,i+3)).join('')}</ul></details>`:''}`
}

function requestOriginal({info,updated,slot},current){
 const date=new Date(updated*1000)
 const details=info?`Page ${info.page} sur ${info.count} · ${info.checked} page${info.checked>1?'s':''} vérifiée${info.checked>1?'s':''}`:
  `Relecture du ${dateFormat.format(date)} à ${timeFormat.format(date)}`
 const input=document.createElement('input')
 input.type='file'
 input.accept='.pdf,application/pdf'
 modal('Reprendre la relecture',`<div class="intake-resume" id="review-instructions">
  <p>Sélectionnez le PDF d’origine sur votre appareil.</p>
  <div class="intake-destination">${icon('contract')}<div>
   <b>${info?`<bdi>${esc(info.name)}</bdi>`:'Nom du fichier non enregistré'}</b>
   <small>${details}</small>
  </div></div>
  <p>Après la lecture du fichier, vous retrouverez <strong>vos masques</strong> et <strong>les pages déjà vérifiées</strong>.</p>
  <small>${icon('lock')}L’original reste sur votre appareil.</small>
 </div>`,()=>{
  if(current()&&!S.locked)input.click()
  else warn.textContent='Rouvrez la relecture dans le bon exercice après la fin de l’enregistrement.'
  return false
 },'Choisir le PDF')
 const dialog=document.querySelector('#dialog')
 const choose=dialog.querySelector('footer .primary'),warn=dialog.querySelector('.warn')
 choose.dataset.reviewPick=''
 choose.insertAdjacentHTML('afterbegin',icon('document'))
 choose.setAttribute('aria-describedby','review-instructions')
 choose.focus()
 const active=()=>dialog.open&&choose.isConnected&&current()
 input.onchange=async()=>{
  const file=input.files[0]
  input.value=''
  if(!file||!active())return
  choose.disabled=true
  warn.textContent=''
  try{
   // Vérifier le contenu, même si deux PDF portent exactement le même nom.
   const matches=file.size&&file.size<=20*1024*1024&&await fingerprint(file)===slot
   if(!active())return
   if(!matches){
    warn.textContent='Ce fichier ne correspond pas à cette relecture. Choisissez le PDF d’origine, même s’il a été renommé.'
    return
   }
   await analyzeFiles([file],null,false,null,slot)
  }catch{warn.textContent='Impossible de relire ce PDF. Vérifiez le fichier puis réessayez.'}
  finally{choose.disabled=false}
 }
}

export function mountReviewList(root){
 const panel=root.querySelector('[data-review-list]')
 if(!panel||!canEdit())return
 const actor=S.data.user.id,year=S.id,dialog=document.querySelector('#dialog')
 const current=()=>panel.isConnected&&S.page==='document'&&actor===S.data.user?.id&&year===S.id&&canEdit()
 let generation=0
 async function refresh(){
  if(!current())return
  const request=++generation
  try{
   const entries=await listReviews()
   if(!current()||request!==generation)return
   panel.hidden=!entries.length
   panel.innerHTML=entries.length?panelContent(entries):''
   panel.onclick=e=>{
    const btn=e.target.closest('[data-review-resume]')
    if(!btn||!current())return
    const entry=entries[Number(btn.dataset.reviewResume)]
    const error=btn.closest('li').querySelector('[data-review-error]')
    const warn=text=>{error.hidden=false;error.textContent=text}
    error.hidden=true
    if(S.locked)return warn('Attendez la fin de l’enregistrement avant de reprendre.')
    if(entry.source){
     const doc=stored(entry.source)
     if(!doc||!S.data.view.library?.restricted?.[entry.source])
      return warn('La version interne a changé ou n’est plus disponible. Vérifiez la bibliothèque.')
     if(S.data.view.exercise.state!=='Brouillon')return warn('Le remplacement de cette version nécessite un exercice en brouillon.')
     return copyStored(doc.id,entry.slot)
    }
    requestOriginal(entry,()=>current()&&btn.isConnected)
   }
  }catch{
   if(!current()||request!==generation)return
   panel.hidden=false
   panel.innerHTML=heading+'<p role="alert">Impossible de charger vos relectures. Vous pouvez toujours choisir le PDF d’origine ci-dessous.</p><button type="button">Réessayer</button>'
   panel.onclick=e=>{if(e.target.closest('button'))refresh()}
  }
 }
 // Une seule actualisation à la fermeture, même après de nombreux masques.
 panel.addEventListener('reviews-changed',()=>{
  if(dialog.open)dialog.addEventListener('close',refresh,{once:true})
  else refresh()
 })
 refresh()
}
