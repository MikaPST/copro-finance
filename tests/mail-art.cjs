// Préparation facultative des PNG transparents à partir des illustrations du portail.
// Exécuter explicitement avec --generate après une modification des dessins.
const fs=require('node:fs')
const {chromium}=require('playwright')
const names={maintenance:'admin',invitation:'contacts',smtp:'syndic',reminder:'year',password:'password'}
const svgModule=source=>'data:text/javascript;base64,'+Buffer.from(source).toString('base64')
const source=file=>fs.readFileSync('public/assets/'+file+'.js','utf8')
async function generate(){
 const module=source('section-art').replace('./patrimoine-art.js',svgModule(source('patrimoine-art')))
  .replace('./ui.js',svgModule('export const esc=String,icon=String'))
 const {bannerArt}=await import(svgModule(module))
 const browser=await chromium.launch({channel:'chrome',headless:true})
 try{
  const page=await browser.newPage({viewport:{width:310,height:204}})
  await page.route('**/*',route=>route.abort())
  for(const [key,kind] of Object.entries(names)){
   const svg=bannerArt(kind)
   if(!svg)throw new Error('Dessin absent · '+kind)
   await page.setContent(`<style>
    body{margin:0;--nav-mint:#b8f3da;--nav-ink:#f4fffa;--nav-bg:#103f36;--nav-hover:#1b5b4e;--brand-primary:#dfb584}
    svg{display:block;color:var(--nav-mint);fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
    .art-paper{fill:var(--nav-ink)}.art-mint{fill:var(--nav-mint)}.art-gold{fill:var(--brand-primary)}.art-teal{fill:var(--nav-hover)}
   </style>${svg}`)
   await page.screenshot({path:'public/assets/brand/mail-'+key+'.png',omitBackground:true})
  }
 }finally{await browser.close()}
}
if(process.argv[2]==='--generate')generate().catch(e=>{console.error(e.message.slice(0,200));process.exitCode=1})
