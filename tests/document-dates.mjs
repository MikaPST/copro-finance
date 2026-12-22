import assert from 'node:assert/strict'
import {analyze,editionDate} from '../public/assets/document-analysis.js'
import {readLedger} from '../public/assets/syndic-tables.js'
import {analyzePdf,reviewType} from '../public/assets/syndic-review.js'

const exercise={id:'2040-2041',start:'2040-10-01',end:'2041-09-30'}
const expected='2041-12-17'
for(const label of [
 'Lyon, le 17/12/2041','Ville,\nle\n17/12/2041','Du 01/10/2040 Au 30/09/2041 Ville, le 17 décembre 2041',
 'Édité le 17.12.2041','Imprimée le 17-12-2041','Date d’édition : 2041-12-17','Émission du relevé\nÉmis le 17/12/2041',
 'DATE D’IMPRESSION : 17 / 12 / 2041','Édition du 17/12/2041\nLyon, le 17/12/2041','Date : 17/12/2041',
])assert.equal(editionDate(label),expected,label)
for(const invalid of [
 'Exercice du 01/10/2040 au 30/09/2041','Date d’échéance 10/10/2041','Date de facture 01/10/2041',
 'Date du relevé 01/10/2040 au 30/09/2041','Édité le 31/11/2041','Ville, le 25/10/2041\nImprimé le 17/12/2041',
 'Montant TTC\n60100000 Eau\nPaiement, le 13/04/2041','Relevé des dépenses\nDate\n01/10/2040',
 'État des dépenses\nDate ; Fournisseur ; Référence ; Poste ; Montant\n21/12/2040 ; Test, le 21/12/2040 ; ABC ; Eau ; 54,00'
])assert.equal(editionDate(invalid),'',invalid)

const cell=(s,x,y)=>({s,x,end:x+25,y})
const period='Du 01/10/2040 au 30/09/2041'
const header=[cell('Cabinet fictif',20,785),cell('État des dépenses',20,760),cell(period,20,730)]
const stamp=[cell('Ville, le',350,730),cell('17/12/2041',420,730)]
const costs=[cell('Montant',280,600),cell('TVA',350,600),cell('60101000 Eau',20,520),
 cell('21/12/2040',10,490),cell('Eau, le 03/12/2040',80,490),cell('60,00',280,490),cell('10,00',350,490),
 cell('Total des charges',20,200),cell('60,00',280,200)]
for(const marker of [stamp,[]]){
 const positions=[[...header,...marker,...costs]]
 const a=analyzePdf({pages:[positions[0].map(c=>c.s).join('\n')],positions},'releve.pdf',exercise,[],[])
 assert.equal(reviewType(a,exercise),'statement')
 assert.equal(a.editionDate,marker.length?expected:'')
 assert.equal(a.drafts.statement[0].date,'2040-12-21')
 assert.equal(a.currentTotal,6000)
}
const compare=code=>readLedger([[cell('Gestion Exemple',20,785),cell('Comparatif budgétaire',20,760),
 cell('Exercice '+period+' Ville, le 17/12/2041',20,730),cell('Charges',210,600),cell('Budget',280,600),cell('Écart',350,600),
 cell(code+' Exemple',20,500),cell('60,00',280,500),
 ...['54,00','60,00','-6,00','90,00','0,00','0,00'].map((s,i)=>cell(s,210+i*70,180))]],exercise,[])
const budget=compare('60101000')
assert.equal(budget.type,'budget')
assert.equal(budget.editionDate,expected)
assert.equal(budget.total,'60,00')
const works=compare('67100000')
assert.equal(works.workComparison,true)
assert.equal(works.editionDate,expected)
const plain=analyze(['Relevé des dépenses\nVille, le 17/12/2041\n21/12/2040 ; Test ; ABC ; Eau ; 60,00\nTotal des dépenses 60,00'],'fictif.pdf')
assert.equal(plain.editionDate,expected)
assert.equal(plain.drafts.statement[0].date,'2040-12-21')
const invoice=analyze(['Facture N° TEST-9\nVille, le 17/12/2041\nDate : 18/12/2040\nTotal TTC : 30,00'],'fictif.pdf')
assert.equal(invoice.drafts.expense[0].date,'2040-12-18')
assert.equal(invoice.editionDate,'')
console.log('Dates d’édition · relevés, comparatifs, travaux, pièces ambiguës et dates des écritures OK')
