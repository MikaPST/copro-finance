// Coordonnées de texte telles que PDF.js les fournit. Aucune base ni pièce réelle.
import assert from 'node:assert/strict'
import {analyzePdf,reviewType} from '../public/assets/syndic-review.js'
import {layout} from '../public/assets/syndic-tables.js'

const ex={id:'2040-2041',start:'2040-10-01',end:'2041-09-30'}
const names=['601 · Eau','602 · Électricité']
const fields=['Tiers','N° pièce','Date comptable','Poste','Compte','Nature','Montant TTC']
const values=[
 ['Eaux fictives','F-123','01/10/2040','Eau','60101000','Facture','+1 200,01 €'],
 ['Eaux fictives','A-076','2041-09-30','Eau','60101000','Avoir','−6,23 EUR']
]
const cell=(str,x,y,width=55)=>({str,transform:[1,0,0,1,x,y],width})
function sheet(sequence,index=0,count=1){
 const at=(column)=>40+sequence.indexOf(column)*100
 const line=(row,y)=>sequence.map((n,j)=>cell(row[n],at(n),y+j%2))
 const first=cell('Relevé des dépenses',40,780,140)
 const period=cell('Exercice du 01/10/2040 au 30/09/2041',40,750,225)
 const out=[first,period,...line(fields,690)]
 for(const [j,row] of values.entries())if(count===1||index===j)out.push(...line(row,650-j*20))
 if(index===count-1)out.push(cell('Total des dépenses',at(6)===40?140:40,150),cell('1 193,78 €',at(6),150))
 out.push(cell('Page '+(index+1)+' sur '+count,350,50))
 return out
}
const series=[5,4,0,3,1,2,6]
const another=[6,0,3,4,1,2,5]
const simple=[1,4,6,0,2]
const inspect=(pages,attrs={},file='releve.pdf')=>analyzePdf({
 pages:pages.map(lines=>lines.map(c=>c.str).join('\n')),positions:pages.map(layout),count:pages.length,...attrs
},file,ex,names,[])
for(const group of [[sheet(series)],[sheet(another)],[sheet(series,0,2),sheet(another,1,2)]]){
 const a=inspect(group)
 assert.equal(reviewType(a,ex),'statement',a.note)
 assert.equal(a.controlled,true)
 assert.equal(a.sourcePage,group.length)
 assert.deepEqual([a.total,a.printedTotal,a.currentTotal,a.workTotal,a.workCount],['1193,78',119378,119378,0,0])
 assert.deepEqual(a.drafts.statement.map(x=>[x.supplier,x.reference,x.amount,x.date,x.type,x.category,x.accountCode,x.page]),[
  ['Eaux fictives','F-123','1200,01','2040-10-01','Facture','601 · Eau','60101000',1],
  ['Eaux fictives','A-076','-6,23','2041-09-30','Avoir','601 · Eau','60101000',group.length]
 ])
}
for(const seq of [simple,[0,1,2,3,6]]){
 const a=inspect([sheet(seq)])
 assert.equal(reviewType(a,ex),'statement',a.note)
 assert.equal(a.drafts.statement[1].type,'Régularisation')
 assert.equal(a.drafts.statement[1].category,names[0])
}
const changed=(from,to)=>sheet(series).map(c=>c.str===from?{...c,str:to}:c)
const refuse=(pages,attrs={},file)=>{
 const a=inspect(pages,attrs,file)
 assert.equal(reviewType(a,ex),'document',a.note)
 assert.ok(!a.controlled)
 assert.deepEqual(a.drafts.statement||[],[])
}
for(const [from,to] of [
 ['Montant TTC','Montant HT'],['Montant TTC','Montant ($)'],['N° pièce','Date'],['Poste','Montant'],['Nature','Type inconnu'],
 ['Avoir','Facture'],['Facture','Avoir'],['Nature','Débit'],['Avoir','Provision'],['Avoir','Ventilation interne'],
 ['1 193,78 €','1 193,79 €'],['1 193,78 €','12345678901,23'],['1 193,78 €',''],['Total des dépenses','Sous-total'],
 ['+1 200,01 €','1 20 0,01'],['+1 200,01 €','1200,010'],['+1 200,01 €','1200,01 HT'],
 ['Eau','Travaux'],['Eau','Répartition'],['Eau','Électricité'],['Eau','—'],['60101000','67100000'],['60101000','45000000'],
 ['60101000','601'],['A-076',''],['A-076','F-123'],['Eaux fictives',''],['01/10/2040','31/09/2040'],
 ['2041-09-30','2041-10-01'],['01/10/2040','20/10/2040 et 25/10/2040'],['Page 1 sur 1','Page 1 sur 2'],
 ['Exercice du 01/10/2040 au 30/09/2041','Exercice 2039-2040'],['Exercice du 01/10/2040 au 30/09/2041',''],
 ['Exercice du 01/10/2040 au 30/09/2041','Période du 02/10/2040 au 30/09/2041']
])refuse([changed(from,to)])
for(const extra of [
 cell('12,34',805,650),cell('HT',805,690),cell('Eau',512,650),cell('0,00',640,125),
 cell('Report',45,670),cell('Exercice 2039-2040',40,715),cell('Votre quote-part',40,715),
 cell('Appel de fonds',40,715),cell('M. ou Mme Exemple',40,715),cell('Madame Exemple',40,715),
 cell('Montants en CHF',40,715),cell('Montants hors taxes',40,715)
])refuse([[...sheet(series),extra]])
const wrong=sheet(series)
wrong.find(c=>c.str==='A-076').transform[4]+=100
refuse([wrong])
refuse([sheet(series,0,2),sheet(simple,1,2)])
refuse([sheet(series,0,2),[]])
for(const flags of [{partial:true},{selection:[1]},{scans:1},{count:2},{incomplete:[1]},{positions:[[]]}])refuse([sheet(series)],flags)
refuse([sheet(series)],{},'Appel de fonds.pdf')
const printed=sheet(series)
const onePage=printed.map(c=>c.str).join('\n')
refuse([printed],{pages:[onePage+'\nTotal des charges 9,00 EUR']})
refuse([printed],{pages:[onePage+'\nTotal des charges 9,00 EUR\nTotal des charges 10,00 EUR']})
console.log('Relevés natifs fictifs validés. Colonnes permutées, références, signes, dates, pages, total et refus vérifiés.')
