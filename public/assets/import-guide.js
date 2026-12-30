import {unitLabel} from './i18n.js'
import {t as l10n, trHtml} from './i18n.js'
import {button,date,esc,icon,money,state as S} from './ui.js'
import {indicatorReport} from './import-indicators.js'
import {normalize} from './finance-ui.js'

export function periodText(e){
 return e.start&&e.end?`${l10n('Du')} ${date(e.start)} ${l10n("au")} ${date(e.end)}`:l10n("Dates à vérifier")
}
export function destination(view){
 const e=view.exercise
 return `<div class="intake-destination">${icon('year')}<div><b>${trHtml("Exercice de destination ·")} <span>${esc(e.id)}</span></b>
  <small>${periodText(e)} · ${trHtml(e.state)}</small></div></div>`
}
export function alreadyStarted(view){
 return Object.values(view.records).some(list=>list.length)||view.totals.budgets.some(n=>n!=null)||view.exercise.state!=='Brouillon'
}

// Une page d'une version antérieure ne justifie pas la nouvelle version du PDF.
export function unlinkedDocuments(view){
 const docs=view.records.document||[]
 const current=new Map(docs.map(doc=>[doc.id,doc.data.file]))
 const legacy=new Map(docs.filter(doc=>doc.data.filename).map(doc=>[doc.data.filename,doc.data.file]))
 const linked=new Set()
 const kinds=['budget','expense','meeting','quote','contract','work']
 const entries=kinds.flatMap(kind=>(view.records[kind]||[]).map(row=>row.data))
 for(const d of [...entries,...(view.initial?.items||[]),...Object.values(view.totals.evidence||{})]){
  for(const ref of d.references||[])linked.add(ref.document?ref.file||current.get(ref.document):legacy.get(ref.file)||ref.file)
  if(d.document&&!(d.references||[]).some(ref=>ref.document===d.document))linked.add(current.get(d.document))
 }
 return docs.filter(({data:d})=>d.file&&!linked.has(d.file)&&!view.library?.restricted?.[d.file])
}

// Le titre permet de raccourcir le parcours. Seul le contenu relu dans
// l'assistant peut déterminer l'exercice et les chiffres à proposer.
export function nextDocument(view){
 if(view.exercise.state!=='Brouillon')return null
 const unlinked=unlinkedDocuments(view)
 for(const [missing,pattern,kind,label] of [
  [view.totals.budgets[1]==null,/\b(?:etat|releve|detail)\b.*\bdepenses?\b/,"Relevé de dépenses",l10n("le relevé")],
  [view.totals.referenceAmount==null,/\b(?:comparatif budgetaire|budget (?:previsionnel|initial|vote|revise))\b/,'Budget',l10n("le budget")]
 ]){
  if(!missing)continue
  const found=unlinked.filter(({data:d})=>{
   const title=normalize(d.title).replace(/_/g,' ')
   if(/\b(?:travaux|tvx|671\d{5}|individuel\w*|personnel\w*|appel de fonds|regul\w*|annexes?|convocation|projet)\b/.test(title))return false
   if(d.category!==kind&&!pattern.test(title))return false
   const years=[...title.matchAll(/\b(20\d\d)\s*[-–—/]\s*(\d{2}|20\d\d)\b/g)]
   return years.length===1&&years[0][1]+'-'+years[0][2].padStart(4,'20')===view.exercise.id
  })
  if(found.length===1)return {doc:found[0],label}
 }
 return null
}

// Les montants sont ceux du tableau de bord. Un PDF classé ou un devis ne vaut pas une dépense.
export function importStatus(view){
 const {records,totals}=view
 const budget=totals.referenceAmount,actual=totals.budgets[1]
 const plans=(totals.byCategory||[]).filter(r=>r.values[totals.referenceIndex]!=null).length
 const charges=(records.expense||[]).filter(r=>r.data.type!=='Provision'&&!r.data.work).length
 const documents=records.document?.length||0
 const missingBudget=budget==null,missingActual=actual==null
 const ready=!missingBudget&&!missingActual
 const proposed=missingBudget&&totals.budgets[3]!=null
 let title=l10n("Budget et dépenses disponibles")
 let advice=l10n("Retrouvez les écarts et les graphiques dans la vue d’ensemble. Vérifiez les montants avant de publier.")
 if(!ready){
  title=missingBudget&&missingActual?l10n("Comment afficher les indicateurs ?"):missingBudget?l10n("Budget de référence à renseigner"):l10n("Dépenses à renseigner")
  const need=[missingBudget?l10n("le budget par poste"):'',missingActual?l10n("l’état des dépenses"):''].filter(Boolean).join(' et ')
  const pv=missingBudget&&records.meeting?.some(r=>r.data.minutes?.includes('Budget '+view.exercise.id+' · '))
  const why=proposed?(l10n("Le budget proposé ne sert pas de référence.")+" "):pv?
   (l10n("Le PV mentionne un budget.")+" "):documents&&missingBudget&&missingActual?
   (l10n("Les PDF sont classés. Il reste à valider les lignes comptables.")+" "):''
  advice=why+(l10n("Vérifiez ou ajoutez")+" ")+need+' pour '+view.exercise.id+'.'
 }
 const guidance=advice
 if(!ready)advice+=(" "+l10n("Les indicateurs apparaissent dès la validation des lignes, sans publication."))
 return {budget,actual,plans,charges,documents,ready,title,advice,guidance}
}

export function importGuide(view,place,before=null){
 const s=importStatus(view)
 const canRecover=view.exercise.state==='Brouillon'&&S.data.user?.edit&&
  (!s.ready||view.totals.budgets[0]==null||view.totals.budgets[2]==null)&&
  (unlinkedDocuments(view).length||S.data.years?.length>1)
 const match=canRecover&&['documents','overview'].includes(place)&&nextDocument(view)
 const recover=canRecover?button('recoverIndicators',match?l10n("Autres documents"):l10n("Compléter les indicateurs"),match?'':'review',match?'':'button-confirm'):''
 const direct=match?button('analyzePdf:'+match.doc.id,(l10n("Vérifier")+" ")+match.label,'review','button-confirm'):''
 const suggestion=match?`<strong>${esc(match.doc.data.title)}</strong> ${trHtml("est déjà classé. Vérifiez les lignes proposées pour")} ${esc(view.exercise.id)} ${trHtml("avant de les ajouter aux indicateurs.")}`:''
 const link=(target,text)=>`<a href="#${target}" class="btn button-confirm"${place==='summary'?' data-act="close"':''}>${text} ${icon('arrow')}</a>`
 if(place==='overview'){
  if(s.ready||view.exercise.state!=='Brouillon')return ''
  return `<aside class="guide-hint"><div><strong>${s.title}</strong><p>${suggestion||esc(s.advice)}</p></div>${direct||recover||link('document',l10n("Compléter dans Documents"))}</aside>`
 }
 const heading=place==='year'?(l10n("Préparer l’exercice")+" ")+esc(view.exercise.id):s.title
 const count=(n,label)=>n+' '+unitLabel(n,label)
 const card=(id,name,value,detail,missing=false)=>{
  const contents=`<span>${icon(id)}${name}</span><b>${value}</b><small>${detail}</small>`
  const cls=`class="guide-card${missing?' todo':''}"`
  if(place==='documents'&&id==='document')return `<div ${cls}>${contents}</div>`
  return `<a ${cls} href="#${id}"${place==='summary'?' data-act="close"':''}>${contents}</a>`
 }
 const model=view.initial.budgetRows?.length||0
 const hint=place==='year'&&model&&s.budget==null?count(model,'poste')+(" "+l10n("dans le modèle.")+" "):''
 const next=place==='documents'||s.ready?'':place==='summary'?
  `<button type="button" class="btn button-confirm" data-intake="more">${icon('add')}${trHtml("Choisir d’autres PDF")}</button>`:link('document',l10n("Ajouter les PDF"))
 const dashboard=s.ready||s.actual!=null||s.budget!=null?link('home',l10n("Voir les indicateurs")):''
 const library=place==='documents'
 const guidance=library?s.guidance:hint+s.advice
 return `<section class="import-guide${library?' library-guide':''}" aria-label="${trHtml("Suivi de l’exercice")}">
  ${library?'':`<div class="guide-head"><h2>${heading}</h2>${place==='summary'?'':place==='year'?(!s.ready&&dashboard||''):dashboard||next}</div>`}
  <div class="guide-cards">
   ${card('document',l10n("Documents"),s.documents+' PDF',place==='documents'?l10n("Dans la bibliothèque"):l10n("Ouvrir la bibliothèque"))}
   ${card('budget',l10n("Budget de référence"),s.budget==null?l10n("À renseigner"):money(s.budget),s.budget==null?l10n("Budget par poste"):esc(totalsLabel(view,s.plans)),s.budget==null)}
   ${card('expense',l10n("Dépenses courantes"),s.actual==null?l10n("À renseigner"):money(s.actual),s.charges?count(s.charges,'écriture'):s.actual==null?l10n("État des dépenses"):l10n("Total de synthèse"),s.actual==null)}
  </div>
  ${library?`<div class="library-guide-next">
    <div>${icon(s.ready?'checked':'review')}<p>${suggestion||esc(guidance)}</p></div>
    <div class="actions">${dashboard}${recover}${direct}</div>
   </div>`:`<p>${esc(guidance)}</p>${recover&&place!=='year'?`<div class="guide-recover">${recover}<span>${trHtml("Relisez les PDF déjà classés ici ou dans un autre exercice et vérifiez les votes associés.")}</span></div>`:''}`}
  ${place!=='year'&&(s.documents||s.actual!=null||s.budget!=null)?indicatorReport(view,before):''}
  ${place==='summary'?`<div class="actions">${next}${dashboard}</div>`:''}
 </section>`
}

function totalsLabel(view,count){
 const label=l10n(view.totals.referenceVersion||'Budget')
 return count?label+' · '+count+' '+unitLabel(count,'poste'):label
}
