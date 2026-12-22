import assert from 'node:assert/strict'
import {analyze} from '../public/assets/document-analysis.js'
import {matchModels,chooseAccount,modelHints,learningChoices,usedSuggestions} from '../public/assets/document-models.js'

const invoice=(heading='FACTURE',date='10/10/2040',issuer='Atelier fictif',amount='16,30',extra='')=>({
 pages:[`${heading} N° Z554
Fournisseur : ${issuer}
Date : ${date}
${extra}
Total TTC : ${amount} EUR`]
})
async function prepare(pdf,models=[],override={}){
 const analysis={...analyze(pdf.pages,'document.pdf'),...override}
 const model=await matchModels(pdf,analysis,models)
 const type=analysis.type
 return {analysis,model,type,payload:{items:analysis.drafts[type]}}
}
const sample=await prepare(invoice())
const [initial]=sample.payload.items
initial.category='Entretien'
const [{request}]=learningChoices([sample])
const saved={...request,enabled:true,rev:1,year:'2040-2041',category:'Entretien',type:'expense'}
const other=await prepare(invoice('AVOIR','06/11/2041','Atélier FICTIF','12,14'),[saved])
assert.deepEqual([other.payload.items[0].category,other.payload.items[0].amount,other.payload.items[0].date],['Entretien','-12,14','2041-11-06'])
assert.equal(learningChoices([other]).length,0)
assert.deepEqual(usedSuggestions(other,other.payload.items),[{key:saved.key,rev:1}])
for(const flag of ['partial','selection','bundle']){
 assert.equal((await prepare({...invoice(),[flag]:true},[saved])).model,null)
}
for(const flag of ['personal','confidential','blocked','discrepancy','ambiguous','uncertain','council','privateReview']){
 assert.equal((await prepare(invoice(),[saved],{[flag]:true})).model,null)
}
assert.equal((await prepare(invoice(undefined,undefined,undefined,undefined,'Catégorie : Frais de gestion'),[saved])).payload.items[0].category,'Frais de gestion')
assert.equal((await prepare(invoice(undefined,undefined,undefined,undefined,'Compte : 61102000'),[saved])).model.supplier,undefined)
assert.equal((await prepare(invoice(),[{...saved,enabled:false}])).payload.items[0].category,'')
assert.equal((await prepare(invoice(undefined,undefined,'Autre entreprise'),[saved])).payload.items[0].category,'')
other.payload.items[0].category='Services'
assert.equal(learningChoices([other])[0].request.rev,1)
assert.equal(learningChoices([sample,other]).length,0)
for(const d of [{work:'travaux'},{type:'Provision'},{type:'Régularisation'},{attach:'ticket'},{garageShare:true},{supplier:'Nom corrigé'}]){
 assert.equal(learningChoices([{...other,payload:{items:[{...initial,...d}]}}]).length,0)
}

const agenda={pages:['Séance du 10/04/2040\nObjet : Suivi\nOrdre du jour : entretien\nDécisions : à revoir']}
const unknown=await prepare(agenda)
unknown.type='meeting'
unknown.kindChosen=true
unknown.payload.items=unknown.analysis.drafts.meeting
const kind=learningChoices([unknown])[0].request
const meeting=await prepare(agenda,[{...kind,type:'meeting',enabled:true,category:'',year:'2040-2041',rev:1}])
assert.match(modelHints(meeting),/Choisir ce type/)
assert.equal(meeting.type,'document')

const headers='Date | Tiers | Pièce | Compte | Montant'
const ledger={pages:[`État des dépenses
${headers}
01/09/2040 | Exemple | C11 | 61100000 | 25,00
02/09/2040 | Autre | C12 | 61100000 | -5,00
Total des dépenses 20,00`]}
const table=await prepare(ledger,[],{controlled:true})
assert.equal(table.payload.items.length,2)
table.payload.items[0].category='611 · Entretien'
assert.equal(learningChoices([table]).length,0)
table.payload.items[1].category='611 · Entretien'
const account={...learningChoices([table])[0].request,type:'statement',account:'61100000',year:'2040-2041',rev:1,category:'611 · Entretien',enabled:true}
const next=await prepare(ledger,[account],{controlled:true})
assert.match(modelHints(next),/611 · Entretien/)
assert.equal(next.payload.items[0].category,'61100000')
next.payload.items[0].category='Poste déjà corrigé'
chooseAccount(next,0)
assert.deepEqual(next.payload.items.map(d=>[d.amount,d.category]),[['25,00','Poste déjà corrigé'],['-5,00','611 · Entretien']])
assert.deepEqual(usedSuggestions(next,next.payload.items),[{key:account.key,rev:1}])
const otherLayout={pages:[ledger.pages[0].replace(headers,'Date | Pièce | Tiers | Compte | Montant')]}
assert.equal(modelHints(await prepare(otherLayout,[account],{controlled:true})),'')
console.log('Modèles locaux · type, fournisseur, compte, libellé explicite, avoir, changements de colonnes et conflits vérifiés.')
