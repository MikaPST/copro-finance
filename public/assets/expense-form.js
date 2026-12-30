import {t as l10n, trHtml} from './i18n.js'
import {state as S,rows,choices,date,esc,icon,money} from './ui.js'
import {alphabet,shortName,numberOf,normalize,categoryIcon,workAccounts,workCode} from './finance-ui.js'

function savedCategories(){
 return [...(S.data.view.initial.budgetRows||[]).map(r=>r[0]),...rows('budget').map(r=>r.data.category),...rows('expense').map(r=>r.data.category)].filter(Boolean)
}
export function exerciseCategories(kind='expense'){
 const names=savedCategories().filter(name=>kind!=='budget'||!/^671(?:\d{5})?(?=\s|·|$)/.test(name.trim()))
 if(kind!=='budget')for(const [code,label] of Object.entries(workAccounts)){
  if(!names.some(n=>workCode(n)===code))names.push(code+' · '+label)
 }
 return [...new Set(names)].sort((a,b)=>alphabet.compare(shortName(a),shortName(b))||alphabet.compare(a,b))
}

// Le rattachement au chantier, et non le libellé, sépare la dépense des charges courantes.
export function workFields(category,account,work,attached=false){
 const code=workCode(category)
 const auto=account.dataset.suggested
 if(!account.value||auto&&account.value===auto){
  account.value=code
  account.dataset.suggested=code
 }else delete account.dataset.suggested
 const pending=!attached&&!!(code||workCode(account.value))
 const conflict=pending&&code&&account.value!==code
 account.setCustomValidity(conflict?l10n("Le compte doit correspondre à la catégorie de travaux choisie."):'')
 work.required=pending
 work.setCustomValidity(pending&&!work.value?(work.options.length>1?l10n("Sélectionnez le chantier concerné."):l10n("Créez le chantier dans Travaux avant de saisir cette dépense.")):'')
 return pending
}

const categoryList=(names,value)=>`<select id="entry-category" name="category" required>
 ${choices([['',l10n("Choisir une catégorie")],...names.map(n=>[n,numberOf(n)?shortName(n)+' · '+numberOf(n):n])],value)}</select>`
const categoryInput=value=>`<input id="entry-category" name="category" type="text" required maxlength="500" placeholder="${trHtml("Nom de la nouvelle catégorie")}" value="${esc(value)}">`
const categoryToggle=adding=>adding?l10n("Choisir dans la liste"):icon('add')+l10n("Nouvelle catégorie")

export function expenseForm(input,category){
 const names=exerciseCategories()
 const hasCategories=savedCategories().length>0
 const suppliers=[...new Set(rows('expense').map(r=>r.data.supplier).filter(Boolean))].sort(alphabet.compare)
 const docs=rows('document').length
 const ex=S.data.view.exercise
 const fromWork=S.page==='work'
 return `<div class="entry-body fin-page">
  <div class="entry-fields">
   ${fromWork?input('work',l10n("Chantier concerné")):''}
   <div class="entry-category">
    <div><label for="entry-category">${trHtml("Catégorie *")}</label>${hasCategories?`<button type="button" data-new-category>${categoryToggle(false)}</button>`:''}</div>
    <div data-category-field>${hasCategories?categoryList(names,category):categoryInput(category)+`<datalist id="entry-posts">${choices(names)}</datalist>`}</div>
    <small data-category-note ${hasCategories?'hidden':''}>${trHtml("La catégorie sera ajoutée à cet exercice avec la dépense.")}</small>
   </div>
   <div class="entry-pair">${input('supplier')}${input('reference',l10n("Référence de la pièce"))}</div>
   <datalist id="entry-suppliers">${choices(suppliers)}</datalist>
   <div class="entry-values">${input('type',l10n("Type"))}${input('amount',l10n("Montant (€)"))}${input('date',l10n("Date d’écriture"))}</div>
   <div class="entry-sign" hidden><small id="entry-hint"></small><button type="button" data-sign hidden></button></div>
   <section class="entry-proof">
    <div class="entry-subhead"><h3>${icon('document')}${trHtml("Justificatif")}</h3>
     <button type="button" id="addRef" ${docs?'':'disabled'}>${icon('add')}${trHtml("Ajouter une page PDF")}</button></div>
    ${input('source',l10n("Source de la dépense"))}
    <div id="refs"></div>
    ${docs?`<details class="entry-document"><summary>${trHtml("Associer un document entier")}</summary>${input('document',l10n("PDF de l’exercice"))}</details>`:`<input type="hidden" name="document" value=""><small>${trHtml("Aucun PDF disponible dans les documents de cet exercice.")}</small>`}
   </section>
   <details class="entry-accounting">
    <summary>${icon('admin')}<span>${trHtml("Détails comptables")}<small>${trHtml("Compte, chantier, transfert et rapprochement")}</small></span></summary>
    <div class="entry-advanced">
     <div class="entry-pair">${input('accountCode',l10n("Compte du syndic"))}${input('nature')}</div>
     ${S.data.schema?.expense?.ledgerReference?input('ledgerReference',l10n("Référence sur le relevé du syndic")):''}
     <div class="entry-pair">${fromWork?'':input('work')}${input('transferGroup')}</div>
     ${input('garageShare')}
     ${input('matched',l10n("Dépense rapprochée"))}
     ${input('reconciliation')}
    </div>
   </details>
   ${input('share',l10n("Inclure dans la prochaine publication"))}
   <small class="entry-required">${trHtml("* Champs obligatoires")}</small>
  </div>
  <details class="entry-preview" ${matchMedia('(min-width: 930px)').matches?'open':''}>
   <summary>${trHtml("Aperçu du ticket")}</summary>
   <div class="entry-paper">
    <div class="entry-post" data-preview-post></div>
    <h3 data-preview-vendor></h3>
    <div class="entry-id" data-preview-id></div>
    <div class="entry-date" data-preview-date></div>
    <div class="entry-net"><span data-preview-label></span><strong data-preview-amount></strong></div>
    <span class="entry-scope" data-preview-scope></span>
   </div>
  </details>
  <span hidden data-period>${trHtml("Exercice")} ${esc(ex.id)}${ex.start&&ex.end?' · '+date(ex.start)+' – '+date(ex.end):''}</span>
 </div>`
}

// Appliquer à l’aperçu la même précision et les mêmes séparateurs qu’à Finance::cents.
export function amountInCents(text){
 const raw=text.replace(/[ \u00a0\u202f]/g,'').trim()
 const match=raw.match(/^([+-]?)(\d{1,10})(?:[,.](\d{1,2}))?$/)
 if(!match)return null
 return (match[1]==='-'?-1:1)*(Number(match[2])*100+Number((match[3]||'').padEnd(2,'0')))
}

export function setupExpenseForm(dialog){
 const get=q=>dialog.querySelector(q)
 const form=get('form')
 const field=name=>form.elements.namedItem(name)
 const value=name=>field(name).value.trim()
 const ex=S.data.view.exercise
 const names=exerciseCategories()
 const title=get('#modalTitle')
 const period=get('[data-period]')
 title.insertAdjacentHTML('beforebegin',icon('expense'))
 period.hidden=false
 title.append(period)
 const share=field('share').closest('label')
 get('footer').prepend(share)
 field('supplier').setAttribute('list','entry-suppliers')
 field('supplier').placeholder=l10n("Nom du fournisseur")
 field('reference').placeholder=l10n("N° de facture ou de pièce")
 field('amount').placeholder='0,00'
 field('amount').inputMode='decimal'
 field('amount').setAttribute('aria-describedby','entry-hint')
 field('source').placeholder=l10n("Ex. État des dépenses, page 8")
 field('accountCode').inputMode='numeric'
 field('accountCode').pattern='[0-9]{8}'
 field('accountCode').placeholder=l10n("8 chiffres")
 field('accountCode').title=l10n("8 chiffres")
 if(ex.start)field('date').min=ex.start
 if(ex.end)field('date').max=ex.end
 if(field('document').tagName==='SELECT'){
  field('document').options[0].text=l10n("Aucun document entier")
  get('.entry-document').open=!!value('document')
 }
 const sign=get('[data-sign]')
 sign.onclick=()=>{
  const cents=amountInCents(value('amount'))
  if(cents)field('amount').value=(-cents/100).toFixed(2).replace('.',',')
  update()
  field('amount').focus()
 }
 const toggle=get('[data-new-category]')
 if(!toggle)field('category').setAttribute('list','entry-posts')
 let selected=value('category'),draft=''
 const note=get('[data-category-note]')
 if(toggle)toggle.onclick=()=>{
  const adding=field('category').tagName==='SELECT'
  if(adding)selected=value('category')
  else draft=value('category')
  get('[data-category-field]').innerHTML=adding?categoryInput(draft):categoryList(names,selected)
  toggle.innerHTML=categoryToggle(adding)
  note.hidden=!adding
  update()
  field('category').focus()
 }
 function update(){
  const type=value('type'),category=value('category'),raw=value('amount'),n=amountInCents(raw)
  if(toggle&&field('category').tagName==='INPUT'){
   const duplicate=names.find(name=>normalize(name)===normalize(category)||normalize(shortName(name))===normalize(category))
   note.textContent=duplicate?l10n("Cette catégorie existe déjà dans la liste."):l10n("La catégorie sera ajoutée à cet exercice avec la dépense.")
   field('category').setCustomValidity(duplicate?(l10n("Sélectionnez «")+" ")+duplicate+(" "+l10n("» dans la liste.")):category?'':l10n("Indiquez un nom de catégorie."))
   if(duplicate)selected=duplicate
  }
  for(const key of ['supplier','source','reference']){
   field(key).setCustomValidity(field(key).value&&!value(key)?l10n("Ce champ est obligatoire."):'')
  }
  const credit=type==='Avoir',adjustment=type==='Régularisation'
  const invalid=field('amount').value&&n==null?l10n("Saisissez un montant avec deux décimales au maximum."):
   n!=null&&credit&&n>0?l10n("Un avoir doit être négatif."):
   n!=null&&!adjustment&&!credit&&n<0?l10n("Ce type de dépense exige un montant positif ou nul."):''
  field('amount').setCustomValidity(invalid)
  const hint=get('#entry-hint')
  hint.textContent=invalid||(credit?l10n("Pour un avoir, saisissez un montant négatif, par exemple -25,00."):adjustment?l10n("Une régularisation peut être positive ou négative."):'')
  hint.parentElement.hidden=!hint.textContent
  hint.classList.toggle('entry-invalid',!!invalid)
  sign.hidden=!n||(!adjustment&&!invalid)
  sign.textContent=sign.hidden?'':(l10n("Utiliser")+" ")+money(-n)
  field('reconciliation').required=field('matched').checked
  field('reconciliation').closest('label').hidden=!field('matched').checked&&!value('reconciliation')
  field('garageShare').setCustomValidity(field('garageShare').checked&&(!adjustment||value('accountCode')!=='60201500')?
   l10n("La part des garages exige une régularisation sur le compte 60201500."):'')
  get('[data-preview-post]').innerHTML=categoryIcon(category)+'<span>'+esc(shortName(category)||l10n("Catégorie"))+'</span>'
  get('[data-preview-vendor]').textContent=value('supplier')||l10n("Fournisseur")
  get('[data-preview-id]').textContent=type+(value('reference')?' · '+value('reference'):'')
  get('[data-preview-date]').textContent=value('date')?date(value('date')):l10n("Date à renseigner")
  get('[data-preview-label]').textContent=n<0?l10n("En déduction"):l10n("Montant")
  get('[data-preview-amount]').textContent=n==null?'—':money(n)
  get('[data-preview-amount]').classList.toggle('entry-invalid',!!invalid)
  const job=workFields(category,field('accountCode'),field('work'))
  if(job&&(!value('work')||!field('accountCode').validity.valid))get('.entry-accounting').open=true
  get('[data-preview-scope]').textContent=job&&!value('work')?l10n("Travaux · Chantier à sélectionner"):
   type==='Provision'?l10n("Provision · Hors charges courantes"):value('work')?l10n("Travaux · Hors charges courantes"):'Charges courantes'
 }
 form.addEventListener('input',update)
 form.addEventListener('change',update)
 form.addEventListener('invalid',e=>{
  const section=e.target.closest('details')
  if(section)section.open=true
 },true)
 update()
 get('.entry-body').scrollTop=0
 dialog.scrollTop=0
 field('category').focus({preventScroll:true})
}
