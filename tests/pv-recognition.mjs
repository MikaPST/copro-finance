// node tests/pv-recognition.mjs · résolutions fictives, sans fichier du syndic
import assert from 'node:assert/strict'
import {analyzePdf} from '../public/assets/syndic-review.js'
import {otherDecisions,candidates} from '../public/assets/document-checks.js'

const previous={id:'2039-2040',start:'2039-10-25',end:'2040-09-30'}
const current={id:'2040-2041',start:'2040-10-01',end:'2041-09-30'}
const next={id:'2041-2042',start:'2041-10-01',end:'2042-09-30'}
const heading="Procès-verbal de l’assemblée générale du 15 février 2041."
const read=(pages,exercise=current,extra={})=>analyzePdf({
 bundle:'minutes',pages:[heading,...pages],...extra
},'PV collectif.pdf',exercise,[],[])
const adopted='Résolution adoptée à la majorité requise.'
const refused='Résolution rejetée par défaut de majorité en première lecture.'
const initial="Question n° 12 Vote du budget prévisionnel de l’exercice du 1er octobre 2040 au 30 septembre 2041. Le budget est arrêté à la somme de 41 900 €."
const revision="Question n° 20 Modification du budget en cours. L’assemblée générale confirme la modification du budget du 01/10/2040 au 30/09/2041 et l’arrête à la somme de 40 310,00€."
const accounts="Question n° 19 Approbation des comptes. L'assemblée générale approuve en la forme, teneur et imputation, les comptes de l'exercice du 25/10/2039 au 30/09/2040. Charges courantes / budget général : un montant total de 38 820,51€ pour un budget prévisionnel de 39 000,00€."
const agenda=[accounts,adopted+' '+revision,adopted]
const approval={start:previous.start,end:previous.end,page:2,decisionPage:3,amount:3882051,budget:3900000}
const voted={page:2,decisionPage:2,amount:4190000,revision:false,start:current.start,end:current.end}
assert.deepEqual(read([initial+' '+adopted]).decisions,[voted])
const periods=[next,current,previous]
const related=(pages,ex)=>otherDecisions({bundle:'minutes',pages:[heading,...pages]},'pv.pdf',ex,periods).map(x=>[x.kind,x.target])
assert.deepEqual(related(agenda,current),[['approval',previous.id]])
assert.deepEqual(related([initial+' '+adopted],previous),[['initial',current.id]])
assert.deepEqual(related([initial+' '+refused],previous),[])
const source={data:{file:'test',category:'Réunion'}}
const overview={exercise:current,totals:{budgets:[null,null,4031000,null,4031000],referenceAmount:4031000}}
const proposal=read([initial+' '+adopted])
assert.deepEqual(candidates(proposal,overview,source,previous).map(x=>x.kind),['initial'])
assert.deepEqual(candidates(proposal,{...overview,library:{restricted:{test:true}}},source,previous),[])
const gap=candidates(proposal,{exercise:{...current,start:'2040-10-25'},totals:{budgets:[4190000,null,null,null,null],referenceAmount:4190000}},source,current)
assert.equal(gap[0].kind,'period')
assert.match(gap[0].error,/Dates différentes/)
const approveWith=actual=>candidates(read(agenda,previous),{exercise:previous,totals:{budgets:[3900000,actual],referenceAmount:3900000}},source,current)
assert.equal(approveWith(3882051)[0].error,'')
assert.match(approveWith(3882050)[0].error,/diffèrent/)
assert.deepEqual(read([initial.replace('41 900','41 9 00')+' '+adopted]).decisions,[])
assert.deepEqual(read([initial.replace('41 900','123456789012')+' '+adopted]).decisions,[])
assert.deepEqual(read([initial+' '+refused+' Un forfait arrêté à la somme de 60 €. '+adopted]).decisions,[])
assert.deepEqual(read(agenda,previous).approval,approval)
assert.equal(read([accounts.replace('38 820','38 82 0'),adopted],previous).approval,null)
assert.deepEqual(read(agenda,previous).decisions,[])
assert.equal(read(agenda).approval,null)
assert.deepEqual(read(agenda).decisions,[{...voted,page:3,decisionPage:4,amount:4031000,revision:true}])
assert.deepEqual(read(agenda,next).decisions,[])
assert.equal(read(agenda,previous,{originalPages:[1,2,4,5]}).approval,null)
assert.equal(read(agenda,previous,{originalPages:[]}).approval,null)
assert.deepEqual(read(agenda,current,{originalPages:[1,2,4,6]}).decisions,[])
for(const boundary of [refused,'Résolution sans objet.','Question n 20','Question n° 20','Résolution non adoptée.']){
 const tail=boundary+' '+adopted
 assert.equal(read([accounts,tail],previous).approval,null,boundary)
 assert.deepEqual(read([initial,tail]).decisions,[],boundary)
}

const offer="Devis de caméras pour un montant de 7 800,00 € TTC."
const work="L’assemblée générale décide la réalisation des travaux d’installation de caméras pour un montant de 3 050,40 € TTC. Date des travaux : 28/04/2041."
const fees="Honoraires du syndic pour l’installation de caméras. 100 HT soit 120 € TTC."
const second='Question n° 23 a '+fees.replace('100 HT soit 120 €','75 HT soit 90 €')+' Résolution adoptée en 2ème lecture.'
const adoptedWork=work+' '+adopted
const feePage=refused+' '+second
const cameraPages=[adoptedWork,'Question n° 23 '+fees,feePage]
const camera={title:'Installation de caméras',date:'2041-02-15',plannedDate:'2041-04-28',cost:305040,fee:9000,amount:314040,page:2,feePage:4}
assert.deepEqual(read(cameraPages).work,camera)
const scan=feePage.replace('90 € TTC','90 TIC')
assert.deepEqual(read([adoptedWork,fees,scan]).work,camera)
assert.equal(read([adoptedWork,fees,scan.replace('75 HT','HT')]).work,undefined)
assert.equal(read([adoptedWork,fees,scan.replace('adoptée','rejetée')]).work,undefined)
assert.equal(read([adoptedWork,fees,scan.replace('90 TIC','9 0 TIC')]).work,undefined)
assert.equal(read(cameraPages,previous).work,undefined)
assert.equal(read(cameraPages,current,{originalPages:[1,2,4,5]}).work,undefined)
assert.equal(read(cameraPages,current,{originalPages:[]}).work,undefined)
assert.equal(read([offer,fees+' '+adopted]).work,undefined)
assert.equal(read([adoptedWork.replace('3 050','30 50'),fees+' '+adopted]).work,undefined)
assert.equal(read([work+' '+refused,fees+' '+adopted]).work,undefined)
assert.equal(read([work+' Question n 22 '+adopted,fees+' '+adopted]).work,undefined)
assert.equal(read([adoptedWork,fees+' '+refused+' '+adopted]).work,undefined)
assert.equal(read([adoptedWork,fees+' '+refused+' '+second.replace('caméras','fenêtres')]).work,undefined)
assert.equal(read([adoptedWork,fees+' '+adopted,fees+' '+adopted]).work,undefined)
assert.equal(read([adoptedWork,adoptedWork,fees+' '+adopted]).work,undefined)
assert.equal(read(['Appel de fonds individuel\nMontant de votre appel\nTantièmes et quote-part',...cameraPages]).confidential,true)
console.log('PV · exercices distincts, approbation, budgets, honoraires en seconde lecture et refus vérifiés.')
