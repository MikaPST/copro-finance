import {state as S,rows,esc,icon,money} from './ui.js'

const groups={contract:'contract',price:'contract',work:'work',quote:'work',saving:'saving'}
const pair=(a,b)=>`<div class="pat-pair">${a}${b}</div>`

export function patrimoineForm(kind,input,d,confirming){
 if(!Object.hasOwn(groups,kind))return ''
 const shared=kind==='saving'||kind==='work'
 const linked=d.document||d.references?.length
 const fields={
  saving:()=>`${input('title','Économie suivie')}
   ${pair(input('status','Avancement'),input('amount'))}
   ${confirming?`<small class="pat-advice">Estimation de ${money(d.amount)}. Vérifiez le montant obtenu et la source avant de remplacer cette estimation.</small>`:''}
   ${pair(input('period'),input('baseline','Base de comparaison'))}
   ${input('method','Comment avez-vous calculé cette économie ?')}
   <small>Une seule fiche par période et base de comparaison. Modifiez la fiche quand le montant est confirmé.</small>`,
  work:()=>`${input('title','Nom du chantier')}
   ${pair(input('status','Avancement'),input('amount'))}<small data-budget-hint></small>
   ${pair(input('date','Date de la décision ou de l’étude'),input('plannedDate'))}
   ${d.source==='Résolutions du procès-verbal'&&!d.plannedDate?'<small class="pat-advice">Ancien import. La date indiquée peut être celle des travaux. Vérifiez la date de l’assemblée sur le procès-verbal et complétez les deux champs.</small>':''}
   ${d.source==='Chantier repéré sur le relevé de dépenses'&&d.status==='À étudier'?'<small class="pat-advice">La date initiale vient du relevé. Pour enregistrer un vote, renseignez la date de l’assemblée.</small>':''}
   ${input('decision','Décision de l’assemblée ou objet de l’étude')}`,
  quote:()=>`${input('work')}${input('supplier')}
   ${pair(input('date','Date du devis'),input('amount'))}
   ${input('accepted','Devis retenu pour ce chantier')}
   <small>Seuls les devis retenus entrent dans les engagements. La dépense sera comptée à la saisie de la facture.</small>`,
  contract:()=>`${input('title','Nom du contrat')}${input('supplier')}
   ${pair(input('start'),input('end'))}${pair(input('renewal'),input('notice'))}
   ${input('due','Échéance à surveiller')}
   <small>Indiquez la date à laquelle le Conseil doit agir, en tenant compte du préavis.</small>`,
  price:()=>`${input('contract')}${pair(input('date','Date du tarif'),input('amount'))}
   ${input('source','Référence et fréquence du tarif')}
   <small>Précisez la période couverte pour faciliter la comparaison des tarifs.</small>`
 }
 return `<section class="pat-form">
  <div class="pat-context">${icon(groups[kind])}Exercice ${esc(S.id)}<span>${shared?'Patrimoine':'Conseil syndical'}</span></div>
  ${fields[kind]()}
  ${shared?input('source'):''}
  <details class="pat-evidence" ${linked?'open':''}>
   <summary>Justificatifs PDF ${d.references?.length?'· '+d.references.length:''}</summary>
   ${input('document','Document entier')}
   <div id="refs"></div>
   <button type="button" id="addRef" ${rows('document').length?'':'disabled'}>${icon('add')}Ajouter une page PDF</button>
   ${rows('document').length?'':'<small>Déposez d’abord le PDF dans Documents pour le relier à cette fiche.</small>'}
  </details>
  ${shared?input('share','Inclure cette fiche dans la prochaine publication'):''}
 </section>`
}

export function bindPatrimoineForm(dialog,kind,confirming){
 const fields=dialog.querySelector('form').elements
 dialog.querySelector('form').addEventListener('invalid',e=>{
  const panel=e.target.closest('details')
  if(panel)panel.open=true
 },true)
 const examples={
  title:{saving:'Réglage des horaires d’éclairage',work:'Réfection du hall',contract:'Entretien de l’ascenseur'}[kind],
  period:'Octobre à décembre',baseline:'Factures de la même période l’an dernier',
  method:'Indiquez les montants comparés et le calcul effectué.',amount:'0,00',
  notice:'3 mois',renewal:'Reconduction annuelle',
  source:kind==='price'?'Avenant, tarif mensuel TTC':kind==='work'?'PV d’assemblée, résolution 12':'Factures comparées'
 }
 for(const [name,text] of Object.entries(examples)){
  const el=fields.namedItem(name)
  if(el&&text)el.placeholder=text
 }
 if(fields.amount)fields.amount.inputMode='decimal'
 if(kind==='contract'){
  const dates=()=>{fields.end.min=fields.start.value;fields.start.max=fields.end.value}
  fields.start.oninput=fields.end.oninput=dates
  dates()
 }
 if(kind==='work'){
  const tip=()=>{
   const study=fields.status.value==='À étudier'
   dialog.querySelector('[data-budget-hint]').textContent=study?
    'Un montant à l’étude reste hors du budget voté.':'Laissez ce champ vide si le montant du vote est inconnu.'
  }
  fields.status.onchange=tip
  tip()
 }
 const first=confirming?fields.amount:[...fields].find(el=>el.required&&!el.value)||fields[0]
 first.focus({preventScroll:true})
 if(confirming)first.select()
}
