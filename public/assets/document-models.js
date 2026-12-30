import {t as l10n, trHtml} from './i18n.js'
import {state as S,api,esc,button,modal,notify,date,canEdit} from './ui.js'
import {normalize} from './finance-ui.js'
import {types,key} from './document-analysis.js'
import {digestHex} from './document-crypto.js'

// Seule la succession de rubriques connues décrit une mise en page. Les valeurs
// libres, numéros, dates, références et noms de fichiers ne font pas partie du modèle.
const markers=[
 /^(?:facture|avoir|note de credit)\b/,/^(?:offre|devis|proposition commerciale)\b/,
 /^(?:contrat|convention|abonnement)\b/,/^(?:reunion|proces.verbal|compte.rendu|assemblee|convocation|seance)\b/,
 /^(?:releve|etat|grand livre|detail|synthese|recapitulatif)\b/,/^(?:comparatif|budget|previsionnel)\b/,
 /^(?:fournisseur|emetteur|vendeur|societe|raison sociale|prestataire|entreprise)\b/,
 /^(?:date|emis|emise|le \d)/,/^(?:reference|ref\b|numero|piece)\b/,/^(?:objet|intitule|titre)\b/,
 /^(?:poste|rubrique|categorie)\b/,/^(?:compte|code|cle|libelle|designation)\b/,
 /^(?:total |montant )?(?:ht|hors taxes)\b/,/^(?:total |montant )?tva\b/,
 /^(?:total |montant |prix )?(?:ttc|toutes taxes)\b/,/^(?:total|montant|net a payer)\b/,
 /^(?:exercice|periode|du \d)/,/^(?:ordre du jour|agenda)\b/,/^(?:resolution|decisions?|suites?|actions?)\b/,
 /^(?:duree|debut|fin|date d.effet|echeance)\b/,/^(?:preavis|renouvellement|reconduction)\b/
]
async function signature(format,...parts){
 const bytes=new TextEncoder().encode(JSON.stringify([format,...parts]))
 return digestHex(bytes)
}
const ordinary=d=>d&&!d.work&&!d.attach&&!d.transferGroup&&!d.garageShare&&d.type!=='Provision'&&
 d.nature!=='Ventilation interne'&&!/^671/.test(d.accountCode||'')
const usableAccount=d=>ordinary(d)&&/^\d{8}$/.test(d.accountCode)
const supplierId=s=>key(s||'')
const reference=r=>'n° '+r.key.slice(0,6)
const models=()=>S.data.documentModels||[]

export async function matchModels(pdf,a,rules=models()){
 if(!globalThis.crypto?.subtle||pdf.partial||pdf.selection||a.uncertain||a.ambiguous||a.discrepancy||
    a.blocked||a.personal||a.confidential||a.privateReview||a.council||a.collection||pdf.bundle)return null
 const header=normalize((pdf.pages[0]||'').slice(0,4800)).split(/\r?\n/).slice(0,55)
 const shape=[...new Set(header.map(line=>markers.findIndex(test=>test.test(line.trim()))).filter(x=>x>=0))]
 const ledger=a.type==='statement'&&a.controlled
 if(ledger){
  // L'ordre des colonnes compte. Un compte identique dans un autre format
  // de relevé ne suffit pas pour reproduire une règle.
  const columns=header.join(' ').match(/\b(?:date|libelle|reference|fournisseur|tiers|piece|debit|credit|montant|solde|compte|tva|net|recuperable|charges|poste)\b/g)||[]
  shape.push(...new Set(columns))
 }
 if(shape.length<2)return null
 const registry=new Map(rules.filter(r=>r.scope!=='redaction').map(r=>[r.key,r]))
 const entry=async(scope,qualifier)=>{
  let id=await signature('copro-finance-lecture-2',scope,shape,qualifier)
  if(registry.size&&!registry.has(id)){
   const previous=await signature('origine-lecture-1',scope,shape,qualifier)
   if(registry.has(previous))id=previous
  }
  const rule=registry.get(id)
  return {key:id,scope,rule:rule?.scope===scope?rule:null}
 }
 const result={accounts:[]}
 const invoice=a.drafts.expense?.[0]
 const supplier=supplierId(invoice?.supplier)
 if(!ledger&&!a.controlled&&shape.length>=3&&!['statement','budget'].includes(a.type)){
  result.kind=await entry('type',[a.type,supplier])
 }
 if(a.type==='expense'&&supplier.length>=3&&ordinary(invoice)&&!invoice.accountCode&&
    !/^(?:Poste indiqué|Compte du syndic)/.test(a.reason||'')){
  const found=await entry('supplier',supplier)
  result.supplier={...found,supplier}
  const r=found.rule
  if(r?.enabled&&r.type==='expense'&&r.category){
   invoice.category=r.category
   a.reason=l10n('Poste proposé par le Conseil pour ce fournisseur et ce format · modèle')+' '+reference(r)+' · '+r.year
  }
 }
 if(ledger){
  const accounts=new Map()
  for(const d of a.drafts.statement.filter(usableAccount)){
   if(!accounts.has(d.accountCode))accounts.set(d.accountCode,new Set())
   accounts.get(d.accountCode).add(d.category)
  }
  // Ne jamais écraser le classement d'un relevé, même si le compte est connu.
  for(const [account,posts] of accounts){
   if(posts.size!==1)continue
   const found=await entry('account',account)
   result.accounts.push({...found,account,initial:[...posts][0]})
  }
 }
 return result
}

export function modelHints(item){
 const m=item.model
 if(!m)return ''
 const r=m.kind?.rule
 const hints=[]
 if(r?.enabled&&r.type!==item.type&&types[r.type]&&!item.kindChosen&&
  (!['budget','statement'].includes(r.type)||item.analysis.drafts[r.type]?.length)){
  hints.push(`<div>${trHtml("Le Conseil a classé ce format en «")} ${esc(types[r.type])} ${trHtml("» en")} ${esc(r.year)} ${trHtml("· modèle")} ${esc(reference(r))}.
   <button type="button" data-intake="modelKind">${trHtml("Choisir ce type")}</button></div>`)
 }
 if(item.type==='statement')for(const [i,x] of m.accounts.entries()){
  const r=x.rule
  if(!r?.enabled||r.type!=='statement'||r.account!==x.account||r.category===x.initial)continue
  const n=item.analysis.drafts.statement.filter(d=>d.accountCode===x.account&&usableAccount(d)&&d.category===x.initial).length
  if(n)hints.push(`<div>${trHtml("Compte")} ${esc(x.account)} · ${n} ${trHtml("ligne")}${n===1?'':'s'} ${trHtml("au poste «")} ${esc(x.initial)} ${trHtml("» · modèle")} ${esc(reference(r))}.
   <button type="button" data-account-model="${i}">${trHtml("Proposer «")} ${esc(r.category)} »</button></div>`)
 }
 return hints.length?`<div class="model-hints"><strong>${trHtml("Suggestions du Conseil")}</strong>${hints.join('')}</div>`:''
}

export function chooseAccount(item,index){
 const match=item.model?.accounts[index]
 if(!match?.rule?.enabled||item.type!=='statement')return
 for(const d of item.analysis.drafts.statement){
  if(usableAccount(d)&&d.accountCode===match.account&&d.category===match.initial){
   d.category=match.rule.category
   match.used=true
  }
 }
}

export function usedSuggestions(item,lines){
 const m=item.model
 if(!m||lines[0]?.attach)return []
 const used=[]
 const remember=r=>{if(r?.enabled&&r.type===item.type)used.push({key:r.key,rev:r.rev})}
 if(m.kind?.used)remember(m.kind.rule)
 if(item.type==='expense'&&lines[0]?.category===m.supplier?.rule?.category)remember(m.supplier?.rule)
 if(item.type==='statement')for(const x of m.accounts){
  if(x.used&&lines.some(d=>d.accountCode===x.account&&d.category===x.rule.category))remember(x.rule)
 }
 return used
}

export function discardSuggestions(item){
 const m=item.model
 if(!m)return
 const a=item.analysis
 const invoice=a.drafts.expense?.[0]
 if(invoice&&m.supplier?.rule?.enabled&&invoice.category===m.supplier.rule.category)invoice.category=''
 if(m.kind?.used&&item.type===m.kind.rule.type){
  item.type='document'
  item.contractSelected=false
 }
 for(const x of m.accounts.filter(x=>x.used)){
  for(const d of a.drafts.statement){
   if(usableAccount(d)&&d.accountCode===x.account&&d.category===x.rule.category)d.category=x.initial
  }
 }
 item.model=null
 a.reason=''
}

// Les propositions se construisent à partir des valeurs finales relues, après
// les éventuelles corrections et suppressions de lignes de l'aperçu.
export function learningChoices(items){
 const options=new Map()
 function add(item,m,index,category,summary){
  if(!m||m.rule&&!m.rule.enabled)return
  const value=[item.type,category].join('|')
  const prior=options.get(m.key)
  if(prior){
   if(prior.value!==value)prior.conflict=true
   return
  }
  const request={key:m.key,scope:m.scope,index,rev:m.rule?.rev||0}
  options.set(m.key,{item,request,value,summary,unchanged:m.rule?.type===item.type&&m.rule.category===category})
 }
 for(const item of items){
  const m=item.model,lines=item.payload.items,d=lines[0]
  if(!m||item.risks?.length||item.partial||d?.attach)continue
  if(m.kind&&item.kindChosen&&item.type!==(m.kind.rule?.type||item.analysis.type)&&
      ['meeting','expense','quote','contract','document'].includes(item.type)){
   add(item,m.kind,0,'','Proposer le classement « '+types[item.type]+' » pour ce format')
  }
  if(item.type==='expense'&&m.supplier&&ordinary(d)&&['Facture','Avoir'].includes(d.type)&&!d.accountCode&&d.category&&
     supplierId(d.supplier)===m.supplier.supplier){
   add(item,m.supplier,0,d.category,'Proposer « '+d.category+' » pour ce fournisseur et ce format')
  }
  if(item.type==='statement')for(const x of m.accounts){
   const matches=lines.filter(d=>usableAccount(d)&&d.accountCode===x.account)
   const category=matches[0]?.category
   if(!category||matches.some(d=>d.category!==category))continue
   if(category===x.initial&&x.rule?.category!==category)continue
   add(item,x,lines.indexOf(matches[0]),category,'Proposer « '+category+' » pour le compte '+x.account+' de ce format')
  }
 }
 return [...options.values()].filter(x=>!x.conflict&&!x.unchanged)
}

export function learningPanel(choices){
 if(!choices.length)return ''
 return `<section class="model-hints" data-learning>
  <b>${trHtml("Retenir pour les prochains imports")}</b>
  <small>${trHtml("Facultatif · pour tous les exercices de la résidence. Seuls le classement et une empreinte de reconnaissance sont conservés dans les modèles. Chaque pièce restera à vérifier.")}</small>
  ${choices.map((x,i)=>`<label><input type="checkbox" data-learn="${i}"><span>${esc(x.summary)}
   <small>${esc(x.item.payload.title||types[x.item.type])}${x.request.rev?' · Remplace la suggestion précédente':''}</small></span></label>`).join('')}
 </section>`
}

export function collectLearning(form,items,choices){
 for(const item of items)delete item.payload.learn
 for(const input of form.querySelectorAll('[data-learn]:checked')){
  const {item,request}=choices[Number(input.dataset.learn)]
  const list=item.payload.learn??=[]
  if(list.length>=50)throw Error(l10n("Sélectionnez au maximum 50 modèles pour un même PDF."))
  list.push(request)
 }
}

const builtins=[
 ['Factures et avoirs','Fournisseur, référence, date, total TTC et contrôle de TVA si disponible.'],
 ['Relevés de dépenses','Tableaux du syndic ou colonnes identifiées. Totaux, transferts et travaux séparés.'],
 ['Budgets et comparatifs','Postes et total de contrôle. Les votes sont à rapprocher du procès-verbal.'],
 ['Assemblées et Conseil','Rapports, convocations et procès-verbaux. Les décisions restent à confirmer.'],
 ['Devis et contrats','Offres, projets et échéances. La création du contrat reste facultative.']
]
function description(r){
 if(r.scope==='redaction')return 'Copie collective · faux positif de masquage'
 if(r.scope==='supplier')return 'Facture ou avoir · fournisseur et format'
 if(r.scope==='account')return 'Relevé de dépenses · compte '+r.account
 return 'Classement du document'
}
export function openModels(){
 if(!canEdit())return
 const rules=models(),active=rules.filter(r=>r.enabled).length
 modal(l10n("Modèles de lecture"),`<div class="model-library">
  <div class="model-hints"><strong>${active} suggestion${active===1?'':'s'} active${active===1?'':'s'} ${trHtml("· tous les exercices")}</strong>
   <p>${trHtml("Le résumé d’import permet de retenir un classement. Dans une copie collective, choisissez « Faux positif » puis « Retenir ce faux positif » pour reconnaître une page identique lors d’un prochain import.")}</p>
   <small>${trHtml("Chaque page reste à relire. Retrouvez une correction grâce au numéro affiché pendant la relecture. Vous pouvez la suspendre ou l’oublier pour toute la résidence.")}</small></div>
  <details ${rules.length?'':'open'}><summary>${trHtml("Formats reconnus par le lecteur")}</summary>
    <div class="model-formats">${builtins.map(([label,info])=>`<div><b>${label}</b><small>${info}</small></div>`).join('')}</div>
  </details>
  <h3>${trHtml("Suggestions du Conseil")}</h3>
  ${rules.length?`<label>${trHtml("Rechercher")}<input type="search" data-model-search placeholder="${trHtml("Masquage, poste, compte, exercice ou numéro")}"></label>`:`<p>${trHtml("Aucune suggestion enregistrée. Les modèles intégrés restent disponibles.")}</p>`}
  <div data-rules>${rules.map((r,i)=>`<div class="model-rule" data-rule="${i}">
   <div><small>${esc(description(r))}</small><b>${r.scope==='redaction'?(r.type==='representative'?'Représentant professionnel':'Nom ou coordonnées possibles'):esc(r.category||types[r.type])}</b>
    <small>${r.enabled?'Active':'Suspendue'} · ${esc(r.year)} · ${esc(date(r.changed))} · ${esc(reference(r))}</small></div>
   <div>${button('modelToggle',r.enabled?'Suspendre':'Réactiver')}${button('modelDelete',l10n("Oublier"),'','button-danger')}</div>
  </div>`).join('')}</div>
  <p>${trHtml("Une modification ici ne change aucun exercice déjà enregistré. Pour corriger une suggestion, choisissez un autre poste ou type lors du prochain import et retenez ce choix.")}</p>
 </div>`)
 const panel=document.querySelector('#dialog .model-library')
 panel.querySelector('[data-model-search]')?.addEventListener('input',e=>{
  for(const el of panel.querySelectorAll('[data-rule]'))el.hidden=!normalize(el.textContent).includes(normalize(e.target.value))
 })
 panel.onclick=async e=>{
  const target=e.target.closest('button'),row=target?.closest('[data-rule]')
  if(!row)return
  const r=rules[Number(row.dataset.rule)]
  const op=target.dataset.act==='modelDelete'?'delete':r.enabled?'disable':'enable'
  if(op==='delete'&&!window.confirm(l10n("Oublier définitivement cette suggestion pour toute la résidence ? Les documents et les écritures sont conservés.")))return
  target.disabled=true
  try{
   const updated=await api('documentModel',{key:r.key,rev:r.rev,op,...(r.scope==='redaction'?{scope:r.scope}:{})})
   S.data.documentModels=updated
   if(panel.isConnected&&panel.closest('dialog')?.open)openModels()
  }catch(error){
   panel.closest('form').querySelector('.warn').textContent=error.message
   if(error.status===409)notify(l10n("Rouvrez les modèles après actualisation."))
  }finally{target.disabled=false}
 }
}
