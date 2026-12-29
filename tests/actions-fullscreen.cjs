// Deux origines fictives, aucune requête réseau. Le navigateur décide de la permission de l’iframe.
const assert=require('node:assert/strict')
const fs=require('node:fs'),path=require('node:path')
const {chromium}=require('playwright')
const host='https://site.example.test',portal='https://portail.example.test'
const template=fs.readFileSync('public/assets/task-share.js','utf8').match(/const snippet=`([^`]+)`/)[1]
const iframe=template.replace('${esc(year)}','2040-2041').replace('${esc(embed.href)}',
 portal+'/?action=publicActions&amp;embed='+'b'.repeat(24)+'#'+'a'.repeat(64))
assert.match(iframe,/ allow="fullscreen"/)
assert.match(iframe,/sandbox="allow-scripts allow-same-origin allow-popups" credentialless/)
const headers={'Content-Security-Policy':"default-src 'self'; sandbox allow-scripts allow-same-origin allow-popups; frame-ancestors "+host}
const html=`<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">
 <link rel="stylesheet" href="/assets/style.css"><link rel="stylesheet" href="/assets/task-labels.css">
 <link rel="stylesheet" href="/assets/task-share.css"><script type="module" src="/assets/task-public.js"></script>
 </head><body class="task-guest"><main id="shared-board"></main></body></html>`
const cards=['Éclairage du hall','Révision des portails','Peinture des paliers'].map((title,status)=>({
 title,status,description:'Intervention dans les parties communes de la résidence.',labels:[{name:'Entretien'}]
}))
const stats={late:0,week:1,dueToday:0,high:0,undated:1,today:'2041-03-08'}
const snapshot={year:'2040-2041',counts:[1,1,1],months:{'2041-03':[1,0,1]},scope:'board',cards,stats}
;(async()=>{
 const browser=await chromium.launch({channel:'chrome',headless:true})
 try{
  const page=await browser.newPage({viewport:{width:1600,height:940}})
  page.setDefaultTimeout(7500)
  let allowed=true,revoked=false
  const errors=[]
  page.on('pageerror',err=>errors.push(err.message))
  await page.route('**/*',async route=>{
   const req=route.request(),url=new URL(req.url())
   if(url.origin===host)return route.fulfill({contentType:'text/html',body:
    '<!DOCTYPE html><style>body{margin:0}iframe{display:block;border:0;max-width:980px;margin:auto}</style>'+
    (allowed?iframe:iframe.replace(' allow="fullscreen"',''))})
   if(url.origin!==portal)return route.abort()
   if(url.searchParams.get('action')==='publicActions'){
    if(req.method()==='GET')return route.fulfill({headers,contentType:'text/html',body:html})
    if(revoked)return route.fulfill({status:404,body:''})
    return route.fulfill({json:{snapshot,permanent:true,expires:null,live:true,embedView:'dashboard'}})
   }
   if(/^\/assets\/(?:[a-z-]+\.(?:css|js)|fonts\/[a-z0-9-]+\.woff2)$/.test(url.pathname))
    return route.fulfill({path:'public'+url.pathname})
   return route.abort()
  })
  const frame=page.frameLocator('iframe'),main=frame.locator('#shared-board')
  const enter=frame.getByRole('button',{name:'Plein écran',exact:true})
  const leave=frame.getByRole('button',{name:'Quitter le plein écran'})
  const refresh=()=>main.evaluate(()=>document.dispatchEvent(new Event('visibilitychange')))
  const capture=async name=>{
   if(process.env.TEST_SCREENSHOTS)await page.screenshot({path:path.join(process.env.TEST_SCREENSHOTS,name+'.png')})
  }
  await page.goto(host)
  await enter.waitFor()
  await frame.locator('.task-public-dashboard').waitFor()
  await main.evaluate(()=>document.fonts.ready)
  await capture('cadre')
  await enter.click()
  await leave.waitFor()
  assert(await page.evaluate(()=>document.fullscreenElement?.tagName==='IFRAME'))
  await main.evaluate(()=>new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(done))))
  assert(await main.evaluate(el=>el.clientWidth>1140&&el.scrollWidth===el.clientWidth))
  await capture('plein-ecran')
  await frame.getByRole('button',{name:'Tableau',exact:true}).click()
  await frame.locator('.task-public-open').first().click()
  await frame.getByRole('button',{name:'Fermer le détail'}).click()
  snapshot.cards[0].title='Éclairage révisé'
  await refresh()
  await frame.getByText('Éclairage révisé').waitFor()
  await leave.click()
  await enter.waitFor()
  await page.waitForFunction(()=>!document.fullscreenElement)
  await frame.locator('.task-public-board').waitFor()
  await page.setViewportSize({width:320,height:710})
  assert(await main.evaluate(el=>el.scrollWidth===el.clientWidth))
  await capture('mobile')
  await page.setViewportSize({width:1600,height:940})
  snapshot.scope='dashboard'
  snapshot.cards=[]
  await refresh()
  await frame.locator('.task-public-switch').waitFor({state:'detached'})
  await enter.click()
  await leave.waitFor()
  assert.equal(await frame.locator('.task-public-board').count(),0)
  revoked=true
  await refresh()
  await frame.getByText('Ce lien est indisponible ou a expiré.').waitFor()
  await page.waitForFunction(()=>!document.fullscreenElement)
  allowed=revoked=false
  await page.reload()
  await frame.locator('.task-public-dashboard').waitFor()
  assert.equal(await frame.locator('.task-screen-toggle').count(),0)
  assert.deepEqual(errors,[])
  console.log('Iframe · plein écran, vues, détail, actualisation, mobile, révocation et ancien code vérifiés.')
 }finally{await browser.close()}
})().catch(err=>{console.error(err);process.exitCode=1})
