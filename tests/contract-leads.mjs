import assert from 'node:assert/strict'
import {contractLeads,mandateFromMinutes} from '../public/assets/contract-leads.js'
import {checkSelection,ledgerOverlap} from '../public/assets/document-recap.js'
import {completeDraft} from '../public/assets/contract-review.js'
import {state} from '../public/assets/ui.js'

const ex={id:'2040-2041',start:'2040-10-01',end:'2041-09-30'}
const date='2041-02-13'
const designation='L’Assemblée générale désigne comme Syndic : La société SAS GESTION TEST Immeuble Exemple'
const dates='Le Syndic Professionnel est désigné lors de l’Assemblée Générale du 13/02/2041. Son contrat prendra effet le 01/06/2041, pour se terminer le 31/03/2042.'
const vote='Résolution adoptée à la majorité requise.'
const mentioned='L’Assemblée autorise à signer le contrat de Syndic professionnel adopté au cours de la présente réunion.'
const parse=(text,seq)=>mandateFromMinutes([designation,dates+' '+text],ex,date,seq)
const mandate={supplier:'GESTION TEST',pages:[1,2],start:'2041-06-01',end:'2042-03-31'}
assert.deepEqual(parse(vote),mandate)
assert.deepEqual(parse(mentioned,[1,5]),{...mandate,supplier:'',pages:[2]})
assert.equal(parse(''),null)
assert.equal(parse(mentioned+' Résolution REJETEE. '+vote),null)
assert.equal(parse('Question n° 8 '+vote),null)
assert.equal(parse('Résolution non soumise au vote. '+vote),null)
assert.equal(mandateFromMinutes([dates.replace('31/03','31/02')+vote],ex,date),null)
assert.equal(mandateFromMinutes([dates+vote],ex,'2041-03-01'),null)
assert.equal(mandateFromMinutes([dates+vote,dates+vote],ex,date),null)
const refs=[1,2].map(page=>({document:'pv',file:'pdf',page}))
const meeting={date,mandateStart:mandate.start,mandateEnd:mandate.end,mandatePages:'1, 2',mandateSupplier:mandate.supplier,references:refs}
const view={records:{meeting:[{data:meeting}]}}
const row={supplier:'SERVICES TEST',amount:12000,date,type:'Facture'}
const split=[1,2].map(i=>({...row,amount:i*4000,reference:'Relevé 2041-02-13 · 61100000 · p. 1 L'+i,ledgerReference:'FA-0100'}))
const leads=contractLeads(view,[],split)
assert.equal(leads.length,2)
assert.deepEqual(leads[0].references,refs)
assert.deepEqual(leads[1],{name:row.supplier,n:2,identified:2,referencesCount:1})
assert.equal(contractLeads(view,[{d:{supplier:mandate.supplier,start:mandate.start}}],[]).length,0)
assert.equal(contractLeads({...view,library:{restricted:{pdf:true}}},[],[]).length,0)
assert.equal(contractLeads(view,[],split.map(({ledgerReference,...rest})=>rest))[1].referencesCount,0)
const invoice={...row,reference:'FA-0100'}
assert.equal(ledgerOverlap(invoice,split).length,2)
assert.equal(ledgerOverlap({...invoice,date:'2041-02-01'},split).length,2)
assert.equal(ledgerOverlap({...invoice,date:'2041-03-01',amount:12100},split).length,0)
assert.equal(ledgerOverlap({...invoice,supplier:'Autre'},split).length,0)
const batch=[{type:'statement',payload:{items:split.map(r=>({...r,amount:(r.amount/100).toFixed(2)}))}},
 {type:'expense',payload:{items:[{...invoice,amount:'120'}]}}]
state.data={view:{records:{},totals:{budgets:[null,null,null,null]}}}
assert.equal(checkSelection(batch).size,1)
assert.equal(checkSelection([...batch].reverse()).size,1)
const doc={id:'doc',data:{category:'Relevé de dépenses',file:'v1'}}
const data={...row,reference:split[0].reference,accountCode:'61100000',references:[{document:'doc',page:1,file:'v1'}]}
const old={records:{expense:[{id:'a',rev:1,data}]}}
const read={type:'statement',controlled:true,drafts:{statement:[{...data,amount:'120',page:1,ledgerReference:'F100'}]}}
assert.equal(completeDraft(old,doc,read)[0].ledgerReference,'F100')
data.amount++
assert.deepEqual(completeDraft(old,doc,read),[])
data.amount--;data.references[0].file='v2'
assert.deepEqual(completeDraft(old,doc,read),[])
console.log('Mandats, références, ventilation, relecture et doublons vérifiés.')
