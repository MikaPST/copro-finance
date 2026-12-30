import {t as l10n, trHtml, locale} from './i18n.js'
import {state as S,esc,icon,modal} from './ui.js'
import {normalize} from './finance-ui.js'
import {individualCall,postalReceipt} from './document-analysis.js'
import {openCollectivePdf,maskPixels,reviewEdge,CopyTooLarge} from './collective-pdf.js'
import {maskTool} from './pdf-redaction.js'
import {voterLines,postalCode,recipientLines,namedLot,privateDetails,uncoveredDetails} from './pdf-mask-hints.js'
import {pdfViewer,mountPdfViewer} from './pdf-viewer.js'
import {redactionKey,copyRules,redactionModels,compareRedactions,recognized,coversRedaction,coversZones} from './redaction-memory.js'
import {reviewJournal} from './review-draft.js'

// Les alertes ne conservent ni texte extrait ni identité. Un numéro de page
// est toujours celui du fichier en cours de lecture.
const uncertain={code:'address',message:l10n("Une formule d’adresse a été repérée. Vérifiez le destinataire.")}

// Dans un PV, « M. ou Mme » peut être répété pour chaque lot. Ne dissocier
// ces civilités du code postal de l'en-tête que sur les lignes de présence
// avec tantièmes. Une adresse ou un destinataire explicite reste prioritaire.
function attendanceRows(body,voters){
 const rows=new Set()
 if(!voters.size||!/proces[-‐‑–]?verbaldel['’]assembleegenerale/.test(body.replace(/\s+/g,'')))return rows
 const heading=/^(?:liste des )?coproprietaires (?:presents?|absents?)(?: (?:et|ou) (?:non )?representes?)?\b/
 let start=0,inList=false
 for(const [index,row] of body.split('\n').entries()){
  const line=row.trim().replace(/\s+/g,' ')
  const title=heading.test(line)
  if(title)inList=true
  if(inList&&voters.has(index)&&/\(\s*\d{1,5}\s*\)/.test(line))rows.add(start)
  else if(line&&!title)inList=false
  start+=row.length+1
 }
 return rows
}

// Une civilité en début de ligne peut suivre « représentée par » sur la
// ligne précédente. Vérifier chaque mention, pas seulement la première.
function postalContext(body,attendance){
 const postal=postalCode.test(body)
 const company=/\b(?:sdc|syndicat de (?:co)?proprietaires|societe|siret|rcs|registre du commerce|siege social|capital social|conditions (?:particulieres|generales))\b/.test(body)
 const contract=/\bcontrat\b/.test(body)
 const titles=/(?:^|[\s,:;])((?:(?:m\.?|monsieur)\s+(?:ou|et)\s+(?:mme\.?|madame)|mme\.?|madame|monsieur|m\.)\s+\p{L}{2,})/gu
 let representative=false
 for(const hit of body.matchAll(titles)){
  const at=hit.index+hit[0].length-hit[1].length
  const before=body.slice(Math.max(0,at-230),at).trimEnd().replace(/\s+/g,' ')
  const after=body.slice(at,at+200).split(/\r?\n/).slice(0,3).join(' ').replace(/\s+/g,' ')
  const lineStart=at===0||/\n[ \t]*$/.test(body.slice(Math.max(0,at-40),at))
  const participant=attendance.has(body.lastIndexOf('\n',at-1)+1)
  const direct=/\b(?:destinataire|a l.attention de|adresse de correspondance)\s*[:\-]?$/.test(before)||
   !participant&&/^(?:m\.?|monsieur)\s+(?:ou|et)\s+/.test(hit[1])||
   /\b\d{1,4}\s*(?:bis |ter )?(?:rue|quai|bd|boulevard|impasse|avenue|allee|chemin|place|route|cours)\b/.test(after)
  const mandate=/\brepresente(?:e|\(e\))?s? (?:ici |legalement )?par\s*[:\-]?$/.test(before)||
   /\b(?:dument habilite|en (?:sa )?qualite de|agissant en qualite de|son gerant)\b/.test(after)
  // Les deux colonnes de signature peuvent être intercalées par l’OCR.
  const signer=contract&&/\bpour le (?:client|prestataire|syndic)\b.{0,75}\breference client\b.{0,75}$/.test(before)&&
   (company||/\bcedex\b/.test(before))
  if(postal&&(direct||(lineStart||participant)&&postalCode.test(after)))return 'recipient'
  if(participant)continue
  if((company&&mandate)||signer){representative=true;continue}
  if(postal&&lineStart)return 'recipient'
 }
 return representative?'representative':null
}

function pageAlert(text){
 const body=normalize(text).replace(/[\u00a0\u202f\t]/g,' ')
 if(postalReceipt(text))return {code:'postal',fixed:true,message:l10n("Preuve de dépôt individuelle.")}
 if(individualCall(text)||/decompte individuel|releve de compte (individuel|coproprietaire)|solde de votre compte|votre quote[- ]part|votre numero de coproprietaire|compte personnel|appel (?:individuel|personnel)/.test(body))
  return {code:'personal',fixed:true,message:l10n("Appel de fonds ou compte individuel.")}
 // Un PV peut mêler une résolution et des noms en fin de page, ou poursuivre
 // une liste sans titre. Une suite de mots et de nombres reste un indice.
 const lines=text.trim().split(/\r?\n/)
 const voters=voterLines(lines)
 const attendance=attendanceRows(body,voters)
 const role=postalContext(body,attendance)
 const normalized=body.split(/\r?\n/).map(line=>line.trim().replace(/ +/g,' '))
 if(role==='recipient'||recipientLines(normalized).size)
  return {code:'recipient',requiresMask:true,message:l10n("Adresse personnelle possible. Masquez le nom et l’adresse complète en laissant les montants visibles.")}
 if(attendance.size)return {code:'attendance',requiresMask:true,message:l10n("Liste de présence du PV. Masquez les noms des participants et des absents avant de garder cette page.")}
 if(normalized.some(namedLot))return {code:'identity',requiresMask:true,message:l10n("Nom et numéro de lot possibles. Masquez ces informations en conservant la décision et les montants.")}
 if(voters.size){
  const end=lines.slice(0,voters.values().next().value).join('\n').length>text.length*.65
  return {code:'votes',message:l10n("Noms de votants et tantièmes possibles")+(end?(" "+l10n("en bas de page")):'')+l10n(". Vérifiez la liste après les résolutions.")}
 }
 if(/(?:^|\n)\s*(?:m\.?|monsieur)\s+(?:ou|et)\s+(?:mme\.?|madame)\s+\p{L}/u.test(body))return uncertain
 if(/formulaire de vote par correspondance/.test(body)&&/je soussigne|nom et prenom|reference coproprietaire/.test(body))
  return {code:'form',message:l10n("Formulaire de vote. Vérifiez les noms, références et signatures.")}
 if(role==='representative')return {code:'representative',message:l10n("Représentant possible d’une société ou de la copropriété. Vérifiez le nom, les coordonnées et les signatures.")}
}

export function pageAlerts(pdf,addressed=false){
 const alerts=new Map()
 for(const [index,text] of pdf.pages.entries()){
  const warning=pageAlert(text)||(index===0&&addressed?uncertain:null)
  const zones=pdf.maskHints?.get(index+1)
  const ink=pdf.signatures?.get(index+1)
  if(ink?.length&&!warning?.fixed){
   // Un paraphe est indépendant du classement du texte. Il n'est jamais
   // écarté par une correction mémorisée sur le nom d'un représentant.
   const detail=warning?.message||(zones?.length?l10n("Nom ou coordonnées possibles."):'')
   const message=ink.length===1?l10n("Signature manuscrite possible."):l10n("Plusieurs signatures manuscrites possibles.")
   alerts.set(index+1,{code:'signature',ink:ink.length,other:warning?.code,requiresMask:!!warning?.requiresMask,
    zones:[...ink,...(zones||[])],message:detail?message+' '+detail:message})
  }else if(warning?.fixed||!zones?.length){
   if(warning)alerts.set(index+1,warning)
  }else{
   const hint=warning||{code:'identity',advisory:true,message:l10n("Nom ou coordonnées possibles. Vérifiez les zones indiquées.")}
   alerts.set(index+1,{...hint,zones})
  }
  const alert=alerts.get(index+1),targets=pdf.privateTargets?.get(index+1)
  if(privateDetails(alert)&&targets?.length)alert.targets=targets
 }
 return alerts
}
export const sensitivePages=pdf=>[...pageAlerts(pdf).keys()]

// Une validation manuelle d'un tracé ambigu ne vaut que pour la zone relue.
// La copie compressée peut décaler les bords de quelques pixels.
export function sameInk(before,after){
 if(after.code!=='signature')return true
 if(!before?.ink||!after.ink||before.other!==after.other||before.ink!==after.ink||
    before.zones.length!==after.zones.length)return false
 const remaining=new Set(before.zones.keys())
 return after.zones.every((zone,i)=>{
  for(const j of remaining){
   if((j<before.ink)!==(i<after.ink))continue
   if(zone.every((edge,k)=>Math.abs(edge-before.zones[j][k])<=.015)){
    remaining.delete(j)
    return true
   }
  }
  return false
 })
}

// Une exception vise uniquement le même indice sur la même page du même PDF.
// Toute alerte différente ou non révisable reste à traiter.
export function checkCopyAlerts(result,copy,exceptions,rules=[],originalAlerts){
 const pending=new Map(),reviewed=new Map()
 const remembered=new Set(rules.map(r=>r.page))
 for(const [i,original] of copy.kept.entries()){
  if(exceptions.has(original))reviewed.set(i+1,exceptions.get(original))
 }
 for(const [n,warning] of result.alerts||[]){
  const original=copy.kept[n-1]
  const before=originalAlerts?.get(original)
  if(!warning.fixed&&!warning.requiresMask&&warning.code===reviewed.get(n)&&sameInk(before,warning)&&
    (remembered.has(n)?coversRedaction(before,warning):coversZones(before,warning)))continue
  pending.set(original,warning)
 }
 if(!pending.size){
  result.reviewedAlerts=reviewed
  result.risks=[]
 }
 return pending
}

export function pageMap(pages){
 const ranges=[]
 for(let i=0;i<pages.length;i++){
  const start=i
  while(pages[i+1]===pages[i]+1)i++
  const range=(from,to)=>from===to?String(from):from+'–'+to
  ranges.push(range(start+1,i+1)+' → '+range(pages[start],pages[i]))
 }
 return ranges.join(' · ')
}

// Une barre commune au fichier, à ses lots et aux contrôles qui suivent.
// Les reprises de compression ou de lecture ne remettent pas le compteur à zéro.
export function readingProgress(bar,rate,status,label,fraction,n,count){
 const value=Math.max(bar.value,Math.min(1,fraction)*bar.max)
 const percent=Math.floor(value*100/bar.max)+' %'
 if(value!==bar.value)bar.value=value
 if(rate&&rate.textContent!==percent)rate.textContent=percent
 const text=count?`${label} · Page ${n} ${l10n("sur")} ${count}`:label
 if(status.textContent!==text)status.textContent=text
 bar.setAttribute('aria-valuetext',percent+' · '+text)
}

// Fenêtre locale. Aucun octet du fichier n'est envoyé par ce module.
export async function reviewCopy(options){
 const {file,hash,source,year,alerts=new Map(),draft={},required=[],existing=false,onBack,onSkip,onReady}=options
 const lifetime=new AbortController(),{signal}=lifetime
 let pdf,viewer,active=1,busy=false,ready=0,restoreFrames,tracking=false
 let tooLarge=false,refusedSelection='',prepared=false
 const sizeLabel=bytes=>(bytes/1048576).toLocaleString(locale,{maximumFractionDigits:2})+(" "+l10n("Mio"))
 const locked=new Set(required)
 const flagged=draft.flagged??=new Map(alerts)
 // Pour un destinataire ou un lot, demander une décision avant la création
 // de la copie. Ne jamais retirer silencieusement les chiffres de la page.
 const rejected=draft.rejected??=new Set([...flagged.keys()].filter(n=>!locked.has(n)&&!privateDetails(flagged.get(n))))
 const checked=draft.checked??=new Set(),exceptions=draft.exceptions??=new Map()
 const masks=draft.masks??=new Map(),remaining=draft.remaining??=new Set()
 const candidates=draft.candidates??=new Map()
 const decisions=draft.decisions??=new Map(),ignored=draft.ignored??=new Set()
 const models=redactionModels(S.data?.documentModels)
 const matches=new Map(),keys=new Map()
 const dlg=document.querySelector('#dialog')
 modal(l10n("Créer une copie collective"),`<div class="intake-review copy-editor">
  <div class="copy-pages">
   <div class="copy-title"><b>${trHtml("Pages du PDF")}</b><span>${esc(year)}</span></div>
   <div class="copy-tally">
    <div><span data-copy-tally></span><button type="button" data-copy-find hidden>${trHtml("Alerte suivante")} ${icon('next')}</button></div>
    <progress aria-label="${trHtml("Pages vérifiées ou retirées")}" value="0" max="1"></progress></div>
   <div class="copy-storage">
    <span role="status" data-copy-save>${trHtml("Recherche de votre relecture…")}</span>
    <button type="button" class="link" data-copy-retry hidden>${trHtml("Réessayer")}</button>
    <button type="button" class="link" data-copy-reset hidden>${trHtml("Recommencer")}</button>
    <small>${trHtml("Reprenez sous 30 jours dans Documents → Importations en cours")}${existing?'.':(" "+l10n("avec le PDF d’origine."))}</small>
   </div>
   <p data-copy-note>${trHtml("Ouverture du PDF sur cet appareil…")}</p>
   <div class="copy-grid" aria-label="${trHtml("Pages d’origine")}"></div>
  </div>
  <div class="copy-focus">
   ${pdfViewer(true)}
   <div data-copy-state role="status"></div>
   <div class="copy-recall" hidden>
    <span><b>${trHtml("Page reconnue par le Conseil")}</b><small></small></span>
    <button type="button" data-copy-reconsider>${trHtml("Revoir l’alerte")}</button>
   </div>
   <div class="copy-exception" hidden>
    <label><input type="checkbox" data-copy-exception><span></span></label>
    <label class="copy-learn" hidden><input type="checkbox" data-copy-learn>
     <span><b>${trHtml("Retenir ce faux positif pour la résidence")}</b>
      <small>${trHtml("Si cette page revient à l’identique, elle sera présentée sans cadres. Le Conseil devra toujours la relire.")}</small></span>
    </label>
    <div><button type="button" data-copy-cancel>${trHtml("Annuler")}</button><button type="button" data-copy-accept class="button-confirm" disabled>${trHtml("Confirmer et garder")}</button></div>
   </div>
   <label class="copy-page-check" hidden>
    <input type="checkbox" data-copy-mask-check>
    <span><b></b>${trHtml("J’ai vérifié que les informations personnelles sont masquées et que les éléments utiles restent lisibles.")}</span>
   </label>
   <div class="copy-controls">
    <button type="button" data-copy-remove class="button-danger" disabled>${icon('trash')} ${trHtml("Retirer cette page")}</button>
    <button type="button" data-copy-stay hidden disabled>${trHtml("Valider sans avancer")}</button>
    <button type="button" data-copy-keep class="button-confirm" disabled>${icon('checked')} ${trHtml("Vérifier et garder")}</button>
   </div>
  </div>
 </div>
 <div class="copy-bottom">
  <span data-copy-status role="status"></span>
  <label class="copy-check" hidden><input type="checkbox" data-copy-confirm>
   <span>${trHtml("J’ai vérifié toutes les pages conservées. Elles peuvent être partagées sans information individuelle.")}</span>
  </label>
  <button type="button" class="button-confirm" data-copy-resume hidden><span></span> ${icon('next')}</button>
  <strong data-copy-rate hidden></strong>
  <progress hidden aria-label="${trHtml("Création et analyse de la copie")}" max="1" value="0"></progress>
 </div>`,async()=>{
  if(busy||!valid())return false
  busy=true
  submit.textContent=l10n("Préparation en cours…")
  root.inert=true
  finalCheck.hidden=confirm.disabled=true
  bottom.classList.remove('copy-complete')
  back.textContent=l10n("Annuler l’analyse")
  back.setAttribute('data-copy-stop','')
  back.title=l10n("Arrêter cette analyse et retrouver votre sélection de pages")
  if(skip)skip.disabled=true
  const bar=get('.copy-bottom progress'),rate=get('[data-copy-rate]')
  get('p.warn').textContent=''
  bar.value=0
  bar.hidden=rate.hidden=false
  function report(message,fraction,n,count){
   if(!signal.aborted)readingProgress(bar,rate,get('[data-copy-status]'),message,fraction,n,count)
  }
  function resume(){
   bar.hidden=rate.hidden=true
   root.inert=busy=false
   back.textContent=backTitle
   back.removeAttribute('data-copy-stop')
   back.removeAttribute('title')
   if(skip)skip.disabled=false
   refresh()
  }
  try{
   const pages=kept()
   report(prepared?l10n("Mise à jour de la copie"):l10n("Création de la copie"),0)
   let start=.28
   const copy=await pdf.build(pages,(n,total,compact,detail={})=>{
    if(detail.level){
     start=.52
     report((l10n("Optimisation ·")+" ")+sizeLabel(detail.bytes)+(" "+l10n("d’images · objectif 20 Mio · page d’origine")+" ")+detail.page,
      .40+.12*(detail.level-1+n/total)/detail.levels)
     return
    }
    if(compact)start=.40
    const step=detail.reused===total?l10n("Copie déjà prête"):prepared&&detail.reused?
     (l10n("Mise à jour ·")+" ")+detail.reused+' image'+(detail.reused>1?l10n("s conservées"):(" "+l10n("conservée"))):
     compact?l10n("Optimisation des images pour tenir dans 20 Mio"):l10n("Création de la copie")
    report(step,compact ? .25+.15*n/total : .25*n/total,n,n?total:0)
   },masks)
   signal.throwIfAborted()
   prepared=true
   submit.textContent=l10n("Vérification en cours…")
   const size=sizeLabel(copy.size)
   report((l10n("Copie prête ·")+" ")+size,start)
   const rules=copyRules(pages,decisions,exceptions,masks)
   const pending=await onReady(copy,{count:pdf.count,kept:pages,reviewed:true},signal,
    (msg,f,n,count)=>report(size+' · '+msg,start+(1-start)*f,n,count),exceptions,rules)
   signal.throwIfAborted()
   if(!pending?.size){dispose();return false}
   // L’OCR de la copie peut révéler des noms absents de la couche texte.
   // Garder les autres choix et revenir à la première page d’origine signalée.
   for(const [n,warning] of pending){
    flagged.set(n,warning)
    candidates.delete(n)
    checked.delete(n)
    exceptions.delete(n)
    decisions.delete(n)
    keys.delete(n)
    matches.delete(n)
    if(masks.has(n))remaining.add(n)
    if(privateDetails(warning))rejected.delete(n)
    else if(!locked.has(n))rejected.add(n)
   }
   await compare(pending,(n,f)=>report(l10n("Comparaison avec les corrections du Conseil"),.99+.01*f,n,pdf.count))
   signal.throwIfAborted()
   draft.notice=(l10n("Nouvelle analyse ·")+" ")+size+' · '+pending.size+' page'+(pending.size>1?'s':'')+(" "+l10n("à revoir. Les autres vérifications sont conservées."))
   report(draft.notice,1)
   resume()
   confirm.checked=false
   note()
   const blocked=[...pending].find(([n,warning])=>locked.has(n)&&warning.fixed)
   await viewer.show(blocked?.[0]??pending.keys().next().value)
   // Le gestionnaire de la fenêtre réactive son bouton à la fin de l’envoi.
   requestAnimationFrame(()=>{if(!signal.aborted)refresh()})
  }catch(error){
   if(!signal.aborted){
    if(error instanceof CopyTooLarge){
     refusedSelection=selection()
     confirm.checked=false
    }
    resume()
    get('p.warn').textContent=error.message||l10n("La création de la copie a été interrompue.")
    if(!tooLarge)get('[data-copy-status]').textContent=prepared?
     l10n("Analyse interrompue. La copie reste disponible dans cette fenêtre."):l10n("Création interrompue. Vos choix restent disponibles.")
    requestAnimationFrame(()=>{if(!signal.aborted)submit.disabled=!valid()||busy})
   }
  }
  return false
 },l10n("Créer et analyser la copie"))
 const form=dlg.querySelector('form'),get=s=>form.querySelector(s)
 const root=get('.copy-editor'),grid=get('.copy-grid')
 const bottom=get('.copy-bottom'),finalCheck=get('.copy-check')
 const maskCheck=get('[data-copy-mask-check]'),stay=get('[data-copy-stay]'),keep=get('[data-copy-keep]')
 const resumeReview=get('[data-copy-resume]')
 const reset=get('[data-copy-reset]'),retry=get('[data-copy-retry]')
 function storage(status){
  if(signal.aborted)return
  const labels={ready:l10n("Sauvegarde automatique"),saving:l10n("Sauvegarde en cours…"),saved:l10n("Relecture enregistrée"),
   restored:l10n("Relecture reprise"),changed:l10n("Alertes modifiées. Relisez les pages concernées."),
   invalid:l10n("Relecture illisible. Recommencez pour la remplacer."),
   unavailable:l10n("Sauvegarde indisponible. Gardez cet onglet ouvert."),
   error:l10n("Relecture non enregistrée. Gardez cet onglet ouvert."),
   conflict:l10n("Une autre fenêtre a modifié la relecture. Vos changements ne sont pas enregistrés.")}
  const label=get('[data-copy-save]')
  label.dataset.copySave=status
  label.textContent=labels[status]
  const issue=['conflict','unavailable','error','invalid'].includes(status)
  if(['saving','error','conflict'].includes(status))window.addEventListener('beforeunload',warnUnsaved,{signal})
  else window.removeEventListener('beforeunload',warnUnsaved)
  label.parentElement.classList.toggle('warn',issue)
  label.parentElement.querySelector('small').hidden=issue
  retry.hidden=status!=='error'
  reset.hidden=!['saved','restored','changed','invalid'].includes(status)
 }
 function warnUnsaved(event){
  event.preventDefault()
  event.returnValue=true
 }
 function checkpoint(){
  if(tracking&&!busy&&!signal.aborted)draft.journal?.save()
 }
 retry.onclick=()=>draft.journal?.save(true)
 reset.onclick=async()=>{
  if(busy||!draft.journal||!window.confirm(l10n("Effacer les masques et les vérifications sauvegardés pour ce PDF et reprendre depuis le début ?")))return
  root.inert=true
  tracking=false
  const removed=await draft.journal.forget()
  if(signal.aborted)return
  if(!removed){root.inert=false;tracking=true;return}
  dispose()
  for(const key of Object.keys(draft))delete draft[key]
  reviewCopy({...options,draft})
 }
 const box=get('.copy-exception'),ack=get('[data-copy-exception]'),accept=get('[data-copy-accept]')
 const learn=get('[data-copy-learn]'),recall=get('.copy-recall')
 const submit=get('footer .primary'),confirm=get('[data-copy-confirm]'),back=get('footer [data-act=close]')
 const release=el=>{for(const canvas of el.querySelectorAll('canvas'))canvas.width=canvas.height=0}
 function dispose(){
  if(signal.aborted)return
  dlg.removeEventListener('close',dispose)
  lifetime.abort()
  viewer?.abort()
  release(root)
  pdf?.close()
 }
 dlg.addEventListener('close',dispose,{once:true})
 back.removeAttribute('data-act')
 const backTitle=existing?l10n("Retour aux documents"):l10n("Retour au PDF")
 back.textContent=backTitle
 back.onclick=()=>{
  dispose()
  // Interrompre aussi le rendu du PDF, puis rouvrir le même brouillon.
  // Les choix de pages restent dans le brouillon. L'accord final est à redonner.
  if(busy)return reviewCopy({...options,draft})
  onBack()
 }
 let skip
 if(onSkip){
  skip=document.createElement('button')
  skip.type='button';skip.className='button-danger';skip.textContent=l10n("Écarter ce PDF")
  skip.onclick=()=>{dispose();onSkip()}
  get('footer').prepend(skip)
 }
 submit.disabled=confirm.disabled=true
 root.querySelector('.copy-focus').inert=true
 const kept=()=>Array.from({length:pdf.count},(_,i)=>i+1).filter(n=>!rejected.has(n))
 const selection=()=>JSON.stringify(kept().map(n=>[n,masks.get(n)]))
 const needsMask=n=>flagged.get(n)?.requiresMask&&(!masks.has(n)||remaining.has(n)||uncoveredDetails(flagged.get(n),masks.get(n)).length>0)
 const pendingAlert=n=>rejected.has(n)||privateDetails(flagged.get(n))&&needsMask(n)
 const reviewingMask=()=>ready===active&&!tool.editing&&box.hidden&&masks.has(active)&&!remaining.has(active)&&!needsMask(active)&&
  !checked.has(active)&&!rejected.has(active)&&!flagged.get(active)?.fixed
 const canConfirm=()=>pdf&&!tool.editing&&box.hidden&&checked.size>0&&checked.size<=200&&
  checked.size===pdf.count-rejected.size&&required.every(n=>checked.has(n))&&
  kept().every(n=>checked.has(n)&&!flagged.get(n)?.fixed&&!needsMask(n))
 const valid=()=>!tooLarge&&confirm.checked&&canConfirm()
 function nextReview(){
  const pending=kept().filter(n=>!checked.has(n))
  return pending.find(n=>n>active)||pending[0]
 }
 // N'activer un rappel que pour une page encore à examiner, ou si le
 // Conseil reprend la même copie après avoir vérifié cette suggestion.
 async function compare(alerts,progress=n=>{get('[data-copy-note]').textContent=(l10n("Comparaison avec les corrections du Conseil · p.")+" ")+n}){
  await compareRedactions({alerts,models,pdf,signal,progress})
  for(const [n,warning] of alerts){
   if(ignored.has(n)||masks.has(n)||checked.has(n)&&!decisions.get(n)?.rev)continue
   const model=recognized(warning,models)
   if(!model)continue
   matches.set(n,model)
   rejected.delete(n)
   candidates.delete(n)
  }
 }
 function note(){
  const pages=[...flagged.keys()].filter(n=>rejected.has(n)).sort((a,b)=>a-b)
  get('[data-copy-note]').textContent=(draft.notice?draft.notice+' ':'')+
   (pages.length?(l10n("Retrait par précaution · p.")+" ")+pages.join(', ')+'. ':'')+
   l10n("La copie ne contient que les images des pages gardées. Les métadonnées et les signatures électroniques sont retirées.")+
   (pdf.signed?(" "+l10n("Conservez le PDF signé en lieu sûr.")):'')
 }
 function resetException(){
  restoreFrames=null
  maskCheck.checked=false
  box.hidden=true
  ack.checked=learn.checked=false
  learn.parentElement.hidden=true
  accept.disabled=true
 }
 async function thumbnail(n){
  const thumb=grid.children[n-1].querySelector('.copy-thumb')
  release(thumb)
  thumb.replaceChildren()
  try{
   const canvas=await pdf.render(n,240)
   if(signal.aborted){canvas.width=0;return}
   if(masks.has(n))maskPixels(canvas,masks.get(n))
   thumb.replaceChildren(canvas)
  }catch{if(!signal.aborted)thumb.textContent=l10n("Aperçu indisponible")}
 }
 const tool=maskTool(root,{signal,masks,pending:candidates,remaining,onFrames:checkpoint,onRemove:()=>change(true),onFalsePositive:restore=>{
  if(busy||ready!==active||!flagged.has(active)||flagged.get(active).fixed||needsMask(active))return
  restoreFrames=restore
  change(false)
 },onMode:editing=>{
  if(signal.aborted)return
  if(editing){resetException();confirm.checked=false}
  if(tool.adjusting&&checked.delete(active)){exceptions.delete(active);decisions.delete(active)}
  refresh()
 },onChange:n=>{
  // Toute modification annule la vérification précédente, y compris si
  // l'on retire le dernier masque d'une page initialement signalée.
  resetException()
  checked.delete(n)
  exceptions.delete(n)
  decisions.delete(n)
  if(matches.delete(n))ignored.add(n)
  remaining.delete(n)
  confirm.checked=false
  if(!masks.has(n)&&flagged.has(n)&&!locked.has(n)&&!privateDetails(flagged.get(n)))rejected.add(n)
  else rejected.delete(n)
  thumbnail(n)
  note()
  refresh()
 }})
 function refresh(){
  const left=pdf.count-rejected.size-checked.size
  const removing=rejected.has(active),verified=checked.has(active),warning=flagged.get(active)
  const match=matches.get(active),review=warning&&!verified&&!match,masked=masks.has(active)
  for(const entry of grid.children){
   const n=Number(entry.dataset.copyPage)
   if((entry.getAttribute('aria-current')==='true')!==(n===active))entry.setAttribute('aria-current',String(n===active))
   const state=rejected.has(n)?'removed':checked.has(n)?'kept':'todo'
   const recognized=matches.has(n)&&state==='todo'
   const suggested=!recognized&&!!flagged.get(n)?.zones?.length&&(!masks.has(n)||remaining.has(n))&&!checked.has(n)&&candidates.get(n)?.length!==0
   const sensitive=state==='todo'&&privateDetails(flagged.get(n))&&needsMask(n)
   if(entry.dataset.state===state&&entry.hasAttribute('data-masked')===masks.has(n)&&entry.hasAttribute('data-suggested')===suggested&&entry.hasAttribute('data-recognized')===recognized&&entry.hasAttribute('data-private-details')===sensitive)continue
   entry.toggleAttribute('data-private-details',sensitive)
   entry.toggleAttribute('data-recognized',recognized)
   entry.toggleAttribute('data-suggested',suggested)
   entry.toggleAttribute('data-masked',masks.has(n))
   entry.dataset.state=state
   entry.querySelector('small').textContent=sensitive?l10n("À masquer"):state==='removed'?(privateDetails(flagged.get(n))?l10n('Retirée'):suggested?(flagged.get(n)?.ink?l10n("Signature possible"):l10n("Masquage proposé")):flagged.has(n)?l10n("Écartée · alerte"):l10n('Retirée')):
    masks.has(n)?(state==='kept'?l10n("Masquée · vérifiée"):l10n("Masquée · à vérifier")):
    state==='kept'?(exceptions.has(n)?l10n("Alerte vérifiée"):l10n("Vérifiée")):recognized?l10n("Reconnue · à relire"):locked.has(n)?l10n("Page citée"):l10n('À vérifier')
  }
  const removed=`${rejected.size} ${l10n("retirée")}${rejected.size>1?'s':''}`
  get('[data-copy-tally]').textContent=`${checked.size} ${l10n("vérifiée")}${checked.size>1?'s':''} · ${removed}`
  get('[data-copy-find]').hidden=![...flagged.keys()].some(n=>n!==active&&pendingAlert(n))
  const progress=get('.copy-tally progress')
  progress.max=pdf.count
  progress.value=pdf.count-left
  get('[data-copy-remove]').disabled=tool.editing||locked.has(active)||removing
  const mandatory=needsMask(active)
  const personal=privateDetails(warning)&&mandatory
  const override=!!review&&!warning.fixed&&!mandatory&&(!masked||remaining.has(active))
  const maskedPage=reviewingMask(),hasNext=active<pdf.count
  maskCheck.parentElement.hidden=!maskedPage
  maskCheck.disabled=!maskedPage
  if(maskedPage)maskCheck.nextElementSibling.querySelector('b').textContent=(l10n("Page")+" ")+active+(" "+l10n("après masquage"))
  stay.hidden=!maskedPage||!hasNext
  stay.disabled=stay.hidden||!maskCheck.checked
  keep.classList.toggle('button-confirm',!override)
  keep.classList.toggle('button-warm',override)
  get('[data-mask-start]').classList.toggle('button-confirm',(override||!!mandatory)&&!tool.adjusting)
  keep.disabled=tool.editing||!!warning?.fixed||!!mandatory||ready!==active||(verified&&!hasNext)||(maskedPage&&!maskCheck.checked)
  keep.textContent=verified?(hasNext?l10n("Page suivante"):l10n("Page vérifiée")):warning?.fixed?l10n("Page protégée"):
   mandatory?l10n("Masquage nécessaire"):
   maskedPage?(hasNext?l10n("Valider et passer à la page suivante"):l10n("Valider cette page")):
   masked&&removing&&!remaining.has(active)?l10n("Réintégrer cette page"):
   review?l10n("Signaler un faux positif"):removing?l10n("Réintégrer cette page"):l10n("Vérifier et garder")
  if(hasNext&&(maskedPage||verified))keep.insertAdjacentHTML('beforeend',icon('next'))
  if(override)keep.insertAdjacentHTML('afterbegin',icon('flag'))
  get('.copy-controls').classList.toggle('mask-actions',maskedPage)
  const canRemove=personal&&!locked.has(active)&&!removing
  keep.hidden=!!canRemove
  get('.copy-controls').hidden=!box.hidden||tool.adjusting||!!mandatory&&!canRemove||!!warning?.fixed
  recall.hidden=!match||tool.editing||ready!==active
  if(!recall.hidden)recall.querySelector('small').textContent=(l10n("Faux positif ·")+" ")+match.year+' · n° '+match.key.slice(0,6)
  const status=get('[data-copy-state]')
  status.hidden=maskedPage
  status.classList.toggle('private-details',!!personal)
  status.classList.toggle('warn',!!removing||!!review||tool.adjusting)
  status.textContent=tool.adding?(l10n("Les masques noirs restent en place. Vérifiez les nouveaux cadres orange.")+" ")+warning.message:tool.adjusting?
   ((masked&&!remaining.has(active)?l10n("Ajustez les masques."):warning?.message||l10n("Masquage proposé."))+(" "+l10n("Déplacez les cadres orange ou ajustez leurs coins."))):
   warning?.fixed&&locked.has(active)?warning.message+(" "+l10n("Cette page justifie une fiche. Remplacement impossible. Gardez cette version en interne et demandez un extrait collectif au syndic.")):
   warning?.fixed?warning.message+(" "+l10n("Cette page individuelle est exclue de la copie. Vous pouvez poursuivre la vérification des autres pages.")):
   personal&&masked&&!remaining.has(active)?l10n("Une partie des coordonnées semble encore visible. Ajustez les masques ou ajoutez une zone pour couvrir le nom, la rue et la ville."):
   personal?warning.message+(removing?(" "+l10n("Page retirée. Masquez les informations pour la reprendre.")):tool.editing?'':(" "+l10n("Utilisez « Masquer une zone » pour tracer un cadre."))):
   mandatory?warning.message+(locked.has(active)?(" "+l10n("Cette page est citée dans un justificatif.")):(" "+l10n("La page reste écartée tant que les noms ne sont pas masqués."))):
   masked&&remaining.has(active)&&review?(l10n("Nouvelle alerte après masquage.")+" ")+warning.message+(" "+l10n("Masquez les informations encore visibles ou retirez la page.")):
   masked&&!removing?(l10n("Le texte et les images sous les masques seront supprimés de la copie.")+" ")+(verified?l10n("Page vérifiée."):locked.has(active)?l10n("Vérifiez que le justificatif reste lisible."):l10n("Vérifiez la page entière avant de la garder.")):
   match&&!verified?l10n("Relisez la page entière avant de la garder. Vous pouvez toujours masquer une zone ou retirer la page."):
   review?warning.message+(" "+l10n("Masquez les informations personnelles ou signalez un faux positif.")):
   removing?l10n("Cette page sera retirée de la copie."):verified?(exceptions.has(active)?l10n("Alerte vérifiée. Cette page sera conservée."):l10n("Cette page sera conservée.")):
   locked.has(active)?l10n("Cette page justifie une fiche. Vérifiez-la avant de la conserver."):
   l10n("Vérifiez les noms, adresses, signatures et données de lot.")
  if(refusedSelection){
   // Retirer puis réintégrer une page redonne exactement la copie refusée.
   const refused=selection()===refusedSelection
   if(refused!==tooLarge){
    tooLarge=refused
    get('p.warn').textContent=refused?l10n("Cette sélection dépasse 20 Mio. Préparez plusieurs copies en gardant moins de pages."):''
   }
  }
  const complete=!busy&&!tooLarge&&canConfirm()
  finalCheck.hidden=confirm.disabled=!complete
  bottom.classList.toggle('copy-complete',complete)
  if(!busy)submit.textContent=tooLarge?l10n("Sélection trop volumineuse"):prepared?l10n("Poursuivre la vérification"):l10n("Créer et analyser la copie")
  submit.disabled=!valid()||busy
  const next=left&&(verified||removing)&&!tool.editing&&box.hidden?nextReview():null
  resumeReview.hidden=!next||busy
  if(next)resumeReview.querySelector('span').textContent=(l10n("Reprendre à la page")+" ")+next
  const summary=get('[data-copy-status]')
  summary.textContent=tool.adjusting&&mandatory&&!masked?l10n("Appliquez les cadres proposés ou choisissez « Masquer moi-même » pour tracer vos zones."):
   tool.adjusting&&override&&masked?l10n("« Faux positif » permet de garder les masques déjà appliqués et de vérifier la nouvelle alerte."):
   tool.adjusting&&override?l10n("« Ignorer » ferme les cadres. « Faux positif » permet de garder cette page après vérification."):
   tool.adjusting?l10n("Appliquez les masques pour voir le résultat avant de garder la page."):
   tool.editing?l10n("Terminez le tracé du masque ou annulez-le pour poursuivre."):
   !box.hidden?(l10n("Après relecture, cochez la case de cette page. « Confirmer et garder »")+" ")+(hasNext?(l10n("ouvrira la page")+" ")+(active+1)+(" "+l10n("sans la valider.")):l10n("vous laissera sur la dernière page.")):
   maskedPage?(l10n("Vérifiez la page")+" ")+active+(" "+l10n("avant de la valider. Vous pouvez encore ajuster les masques.")):
   left?`${l10n("Encore")} ${left} ${l10n("page")}${left>1?'s':''} ${l10n("à vérifier avant la confirmation finale.")}${rejected.size?(" "+l10n("Les pages écartées ne seront pas envoyées.")):''}`:
   !checked.size?l10n("Aucune page à conserver. Écartez le PDF ou réintégrez une page."):
   checked.size>200?l10n("Conservez au plus 200 pages pour l’analyse."):`${checked.size} ${l10n("page")}${checked.size>1?'s':''} ${l10n("à conserver ·")} ${removed}.${existing?(" "+l10n("La version précédente restera interne.")):(" "+l10n("L’original restera sur votre appareil."))}`
  if(complete){
   summary.innerHTML=`<b>${icon('document')} ${trHtml("Validation de la copie entière")}</b>${checked.size} ${trHtml("page")}${checked.size>1?'s':''} ${trHtml("à conserver sur")} ${pdf.count} · ${removed}`
  }
  if(tooLarge)summary.textContent=l10n("Choisissez les pages à retirer pour cette copie. L’original reste intact.")
  // Une modification de masque peut modifier plusieurs ensembles dans le même geste.
  if(tracking)queueMicrotask(checkpoint)
 }
 function change(remove,advance=true){
  const warning=flagged.get(active)
  if(busy||tool.editing||remove&&locked.has(active)||!remove&&(warning?.fixed||needsMask(active)||ready!==active))return
  const match=matches.get(active),key=keys.get(active),maskedPage=!remove&&reviewingMask()
  if(maskedPage){
   if(!maskCheck.checked)return
  }else if(!remove&&match&&!masks.has(active)&&match.key===key){
   exceptions.set(active,warning.code)
   decisions.set(active,{key,code:warning.code,rev:match.rev})
  }else if(!remove&&(warning||masks.has(active))){
   if(masks.has(active)&&!remaining.has(active)){
    // Une page masquée que l'on réintègre doit être relue.
    rejected.delete(active)
    confirm.checked=false
    note()
    refresh()
    return
   }
   if(box.hidden){
    confirm.checked=false
    ack.nextElementSibling.textContent=warning.code==='representative'?
     (l10n("J’ai vérifié toute la page")+" ")+active+l10n(". Les mentions concernent des représentants professionnels. J’ai vérifié les signatures et aucune information privée ne reste à masquer."):
     (l10n("J’ai relu toute la page")+" ")+active+l10n(", y compris le bas. Il s’agit d’un faux positif. Aucun nom de résident, vote nominatif, signature ou renseignement individuel ne figure sur cette page.")
    learn.parentElement.hidden=!key||masks.has(active)||models.has(key)
    box.hidden=false
    refresh()
    ack.focus()
    return
   }
   if(!ack.checked)return
   exceptions.set(active,warning.code)
   if(!learn.parentElement.hidden&&learn.checked&&key&&!masks.has(active))
    decisions.set(active,{key,code:warning.code,rev:0})
  }
  resetException()
  confirm.checked=false
  if(remove){
   checked.delete(active);rejected.add(active);exceptions.delete(active);decisions.delete(active)
   if(matches.delete(active))ignored.add(active)
  }
  else{rejected.delete(active);checked.add(active)}
  note()
  // Après un masque ou un faux positif, suivre l’ordre du PDF. nextReview()
  // saute les pages écartées et revient au début si la fin est atteinte.
  const sequential=!remove&&(maskedPage||!!warning)
  const next=sequential?(active<pdf.count?active+1:null):nextReview()
  if(advance&&next)viewer.show(next)
  else refresh()
 }
 try{
  pdf=await openCollectivePdf(file,signal)
  signal.throwIfAborted()
  if(!pdf.count||pdf.count>1000)throw Error(l10n("Choisissez un document de 1 à 1 000 pages."))
  if(draft.journal)draft.journal.attach(storage)
  else if(hash){
   try{
    draft.journal=await reviewJournal({file,hash,source,year,alerts,draft,count:pdf.count,locked,display:storage,signal})
   }catch{
    signal.throwIfAborted()
    storage('unavailable')
   }
  }else storage('unavailable')
  signal.throwIfAborted()
  const conflict=required.filter(n=>n>pdf.count||flagged.get(n)?.fixed).sort((a,b)=>a-b)
  if(conflict.length)throw Error((l10n("Remplacement bloqué. Ces pages sont citées et ne peuvent pas être conservées dans la copie · p.")+" ")+conflict.join(', ')+l10n(". Gardez cette version en interne et demandez un extrait collectif au syndic. Les justificatifs restent en place."))
  await compare(flagged)
  signal.throwIfAborted()
  note()
  grid.innerHTML=Array.from({length:pdf.count},(_,i)=>`<button type="button" data-copy-page="${i+1}">
   <span class="copy-thumb"></span><b>${trHtml("Page")} ${i+1}</b><small></small></button>`).join('')
  viewer=mountPdfViewer(root,{
   count:pdf.count,settings:draft.zoom??={},render:async(n,pending)=>{
    const canvas=await pdf.render(n,reviewEdge)
    const key=await redactionKey(flagged.get(n),canvas)
    if(!pending.aborted&&!signal.aborted){
     keys.set(n,key)
     if(matches.has(n)&&matches.get(n).key!==key){
      matches.delete(n)
      if(!locked.has(n))rejected.add(n)
      checked.delete(n);exceptions.delete(n);decisions.delete(n)
      confirm.checked=false
      note()
     }
    }
    return canvas
   },
   onPage:n=>{
    tool.clear()
    active=draft.page=n
    resetException()
    ready=0
    refresh()
    grid.children[n-1].scrollIntoView({block:'nearest',inline:'nearest'})
   },
   onReady:n=>{
    if(!flagged.get(n)?.fixed)tool.ready(n,matches.has(n)?[]:flagged.get(n)?.zones,
    {requiresMask:flagged.get(n)?.requiresMask,cited:locked.has(n),allowRemove:privateDetails(flagged.get(n))&&!locked.has(n)&&!rejected.has(n)})
    else if(masks.has(n))maskPixels(get('.pdf-stage canvas'),masks.get(n))
    ready=n
    refresh()
    if(!tracking){draft.journal?.begin();tracking=true}
   }
  })
  get('[data-copy-find]').onclick=()=>{
   const pages=[...flagged.keys()].filter(pendingAlert).sort((a,b)=>a-b)
   viewer.show(pages.find(n=>n>active)||pages[0])
   get('.pdf-viewer').scrollIntoView({block:'nearest'})
  }
  resumeReview.onclick=()=>{
   if(busy||tool.editing||!box.hidden)return
   const next=nextReview()
   if(!next)return
   viewer.show(next)
   get('.pdf-stage').focus({preventScroll:true})
   get('.pdf-viewer').scrollIntoView({block:'nearest'})
  }
  grid.onclick=e=>{
   const el=e.target.closest('[data-copy-page]')
   if(el)viewer.show(Number(el.dataset.copyPage))
  }
  get('[data-copy-remove]').onclick=()=>change(true)
  maskCheck.onchange=refresh
  stay.onclick=()=>{if(reviewingMask())change(false,false)}
  keep.onclick=()=>checked.has(active)?viewer.show(active+1):change(false)
  get('[data-copy-reconsider]').onclick=()=>{
   if(!matches.delete(active))return
   ignored.add(active)
   candidates.delete(active)
   checked.delete(active);exceptions.delete(active);decisions.delete(active)
   if(!locked.has(active))rejected.add(active)
   confirm.checked=false
   note()
   viewer.show(active)
  }
  ack.onchange=()=>{accept.disabled=!ack.checked}
  accept.onclick=()=>change(false)
  get('[data-copy-cancel]').onclick=()=>{
   const restore=restoreFrames
   resetException()
   if(restore)restore()
   else{refresh();get('[data-copy-keep]').focus()}
  }
  confirm.onchange=refresh
  root.querySelector('.copy-focus').inert=false
  await viewer.show(draft.page||kept()[0]||1)
  for(const entry of grid.children){
   if(signal.aborted)return
   await thumbnail(Number(entry.dataset.copyPage))
  }
 }catch(error){
  if(!signal.aborted)get('[data-copy-note]').textContent=error.message
 }
}
