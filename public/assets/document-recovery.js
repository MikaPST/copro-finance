import {t as l10n, trHtml} from './i18n.js'
import {api,canEdit,choices,esc,modal,state as S,url} from './ui.js'
import {normalize} from './finance-ui.js'
import {destination,unlinkedDocuments} from './import-guide.js'
import {analyzeFiles} from './document-intake.js'
import {workComparisonTitle} from './document-analysis.js'

// Les titres orientent la sélection. Seule la relecture du contenu peut justifier une ligne.
function hint(title,exercise){
 const name=normalize(title)
 const [start,end]=exercise.id.split('-')
 const matching=new RegExp(`\\b(?:${start}|${start.slice(2)})[- /–]+(?:${end}|${end.slice(2)})\\b`).test(name)
 if(/preparation.*conseil/.test(name))return l10n("Chiffres de contrôle uniquement")
 if(/rapport.*conseil/.test(name))return l10n("Proposition à vérifier avec le budget")
 if(workComparisonTitle(name))return l10n("Justificatif de travaux · hors budget courant")
 if(/budget|regul\b|comparatif/.test(name)&&matching)return l10n("Budget de la période à vérifier")
 if(/(?:etat|releve).*depenses/.test(name)&&matching)return l10n("Écritures à vérifier")
 if(/convocation|annexes/.test(name))return l10n("Vérifier le contenu et les annexes")
 return ''
}

export function recoverIndicators(){
 const view=S.data.view,e=view?.exercise,user=S.data.user.id
 if(!e||!canEdit()||S.locked||e.state!=='Brouillon'||S.id!==e.id)return
 const here=unlinkedDocuments(view).map(d=>({id:d.id,...d.data,year:e.id}))
 const others=S.data.years.filter(y=>y.id!==e.id)
 const previous=others.filter(y=>y.end<e.start).sort((a,b)=>b.end.localeCompare(a.end))[0]
 const controller=new AbortController()
 const dialog=document.querySelector('#dialog')
 const current=()=>dialog.open&&!controller.signal.aborted&&canEdit()&&S.id===e.id&&S.data.user.id===user&&S.data.view===view&&!S.locked
 const catalog=async year=>(await api('documentCatalog',null,null,{exercise:year})).documents.map(d=>({...d,year}))
 const options=list=>list.map((d,i)=>{
  const local=d.year===e.id
  const reason=hint(d.title,e)
  const href=url('pdf',{exercise:d.year,file:d.id,version:d.file})
  return `<div class="recovery-file">
   <label><input type="checkbox" name="${local?'localPdf':'otherPdf'}" value="${i}">
    <span>${esc(d.title)}<small>${esc(reason||d.category)}</small></span></label>
   <a href="${esc(href)}" target="_blank" rel="noopener" aria-label="${trHtml("Ouvrir")} ${esc(d.title)}">PDF ↗</a></div>`
 }).join('')
 let remote=[],generation=0
 modal(l10n("Compléter les indicateurs"),destination(view)+`<div class="recovery-picker">
  <p>${trHtml("Choisissez le budget par poste et, si vous l’avez, le rapport du Conseil. Pour les dépenses, utilisez le relevé ou les factures. Le lecteur vérifiera aussi les votes dans les PV déjà liés.")}</p>
  <div class="recovery-libraries">
  ${here.length?`<section><h3>${trHtml("PDF sans fiche liée ·")} ${esc(e.id)}</h3>${options(here)}</section>`:''}
  ${others.length?`<section><h3>${trHtml("Depuis un autre exercice")}</h3>
   <label>${trHtml("Bibliothèque d’origine")}<select name="sourceYear">${choices([['',l10n("Choisir un exercice")],...others.map(d=>d.id)],previous?.id)}</select></label>
   <p>${trHtml("Les titres aident au choix. Vérifiez la période sur chaque PDF.")}</p>
   <div data-other-files></div></section>`:''}
  </div>
  <small>${trHtml("Les pièces sélectionnées restent dans leur dossier d’origine. Vous vérifierez les lignes avant tout ajout.")}</small>
 </div>`,async(_data,form)=>{
  if(!current())throw Error(l10n("Rouvrez le bon exercice pour relancer la vérification."))
  const selected=[...form.querySelectorAll('input:checked')].map(input=>(input.name==='localPdf'?here:remote)[Number(input.value)])
  if(!selected.length)throw Error(l10n("Sélectionnez un PDF à relire."))
  const source=selected.find(doc=>doc.year!==e.id)?.year
  const version=generation
  if(source){
   const latest=await catalog(source)
   if(!current()||version!==generation||selected.some(d=>d.year===source&&!latest.some(row=>row.id===d.id&&row.file===d.file)))
    throw Error(l10n("La sélection ou la version du PDF a changé. Rouvrez la vérification."))
  }
  if(!current()||!form.isConnected)return false
  await analyzeFiles(selected.map(d=>({name:d.title+'.pdf',source:d})),null,true)
  return false
 },l10n("Analyser la sélection"))
 dialog.addEventListener('close',()=>controller.abort(),{once:true})
 const form=dialog.querySelector('form'),other=form.querySelector('[data-other-files]')
 form.querySelector('footer').insertAdjacentHTML('afterbegin','<strong role="status" data-pick-status></strong>')
 const refresh=()=>{
  const n=form.querySelectorAll('input:checked').length
  form.querySelector('[data-pick-status]').textContent=n?`${n} ${l10n("PDF sélectionné")}${n>1?'s':''}`:l10n("Choisissez au moins un PDF")
  form.querySelector('footer .primary').disabled=!n
 }
 form.onchange=()=>{generation++;refresh()}
 refresh()
 if(!other)return
 const select=form.elements.sourceYear
 let request=0
 select.onchange=async()=>{
  const ticket=++request
  const year=select.value
  remote=[]
  other.textContent=year?l10n("Lecture des titres…"):''
  refresh()
  if(!year)return
  try{
   const list=await catalog(year)
   if(!current()||ticket!==request)return
   remote=list.sort((a,b)=>Number(!!hint(b.title,e))-Number(!!hint(a.title,e)))
   other.innerHTML=options(remote)||`<p>${trHtml("Aucun PDF disponible.")}</p>`
  }catch{if(ticket===request)other.textContent=l10n("Bibliothèque indisponible. Réessayez ou choisissez les PDF sur votre appareil.")}
 }
 select.onchange()
}
