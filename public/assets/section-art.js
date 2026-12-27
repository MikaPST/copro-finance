import {folder,patrimoineDrawings} from './patrimoine-art.js'
import {esc,icon} from './ui.js'

// Le dossier incliné, les couleurs de la résidence et le halo viennent de Comparatifs.
const paper=`<rect x="87" y="55" width="156" height="119" rx="13" class="art-paper"/>`
const check=`<circle cx="229" cy="145" r="34" class="art-mint" stroke="var(--nav-bg)" stroke-width="6"/>
 <path d="m214 144 11 11 20-22" stroke="var(--nav-bg)" stroke-width="7"/>`
const clip='M-21 -23V30a21 21 0 0 0 42 0v-60a14 14 0 0 0-28 0v60a7 7 0 0 0 14 0v-47'
const drawings={
 ...patrimoineDrawings,
 contacts:`<g transform="rotate(-7 151 105)">
   <rect x="81" y="34" width="132" height="143" rx="14" class="art-gold"/>
   <rect x="193" y="49" width="29" height="32" rx="6" class="art-mint"/>
   <rect x="193" y="86" width="29" height="32" rx="6" class="art-gold"/>
   <rect x="85" y="36" width="125" height="136" rx="12" class="art-paper"/>
   <path d="M104 36v136" stroke="var(--nav-mint)" stroke-width="4"/>
   <path d="M76 59h18m-18 29h18m-18 29h18m-18 29h18" stroke="var(--nav-bg)" stroke-width="8"/>
   <circle cx="156" cy="87" r="34" class="art-mint"/>
   <circle cx="156" cy="78" r="12" class="art-teal"/>
   <path d="M134 109a22 18 0 0 1 44 0q-22 19-44 0Z" class="art-teal"/>
   <path d="M130 135h51m-44 12h38" stroke="var(--nav-hover)" opacity=".68" stroke-width="5"/>
  </g><g transform="translate(222 139) rotate(9)">
   <rect x="-37" y="-25" width="74" height="52" rx="8" class="art-gold" stroke="var(--nav-bg)" stroke-width="6"/>
   <path d="M-32-20 0 5l32-25" stroke="var(--nav-bg)" stroke-width="5" class="art-paper"/>
  </g>`,
 home:`<circle cx="93" cy="66" r="23" class="art-gold"/>
  <path d="M75 164V97l38-25 39 25v67Z" class="art-paper"/>
  <path d="m67 101 46-31 45 31" stroke="var(--nav-bg)" stroke-width="12"/>
  <path d="m67 99 46-31 45 31" stroke="var(--brand-primary)" stroke-width="7"/>
  <rect x="131" y="40" width="82" height="124" rx="4" class="art-gold"/>
  <path d="M124 40h96m-89 39h82m-82 38h82" stroke="var(--nav-ink)" stroke-width="8"/>
  <g class="art-teal">
   <path d="M87 108h14v16H87zm21 0h14v16h-14zm-12 27h18v29H96zM158 132h22v32h-22z"/>
   ${[54,92].map(y=>`<path d="M142 ${y}h13v21h-13zm23 0h13v21h-13zm23 0h13v21h-13z"/>`).join('')}
  </g>
  <path d="M64 166h168" stroke="var(--nav-bg)" stroke-width="7"/>
  <g transform="translate(222 133)" stroke="var(--nav-bg)" stroke-width="5">
   <circle r="45" class="art-mint"/>
   <path d="M0 0v-45A45 45 0 0 1 45 0Z" class="art-paper"/>
   <path d="M0 0h45A45 45 0 0 1-27 36Z" class="art-gold"/>
  </g>`,
 budget:`${folder}
  <path d="M99 35h81l27 27v101q0 11-11 11H99q-11 0-11-11V46q0-11 11-11Z" class="art-paper"/>
  <path d="M180 35v19q0 8 8 8h19" class="art-mint"/>
  <path d="M143 58c-30-13-34 51 0 39m-34-24h27m-27 11h23" stroke="var(--nav-hover)" stroke-width="6"/>
  <path d="M107 121h41m-41 15h33" stroke="var(--nav-hover)" opacity=".65" stroke-width="5"/>
  <path d="M107 154h47" stroke="var(--brand-primary)" stroke-width="6"/>
  <g transform="rotate(9 211 125)">
   <rect x="165" y="65" width="95" height="116" rx="13" class="art-mint" stroke="var(--nav-bg)" stroke-width="6"/>
   <rect x="177" y="78" width="71" height="26" rx="5" class="art-teal"/>
   <path d="M215 91h23" stroke="var(--nav-ink)" stroke-width="4"/>
   <g class="art-teal">
    ${Array.from({length:6},(_,i)=>`<rect x="${178+i%2*22}" y="${113+Math.floor(i/2)*20}" width="15" height="13" rx="3"/>`).join('')}
   </g>
   <rect x="223" y="113" width="25" height="53" rx="5" class="art-gold"/>
   <path d="M229 140h13m-6.5-6.5v13" stroke="var(--nav-bg)" stroke-width="4"/>
  </g>`,
 compare:`${folder}${paper}
  <path d="M106 75h44m-44 10h24" stroke="var(--nav-hover)" stroke-width="4" opacity=".65"/>
  <g class="art-teal">
   <rect x="108" y="121" width="16" height="32" rx="3"/>
   <rect x="138" y="102" width="16" height="51" rx="3"/>
   <rect x="168" y="113" width="16" height="40" rx="3"/>
   <rect x="198" y="82" width="16" height="71" rx="3"/>
  </g>
  <path d="m116 109 30-19 30 10 30-31" stroke="var(--brand-primary)" stroke-width="4"/>
  <circle cx="229" cy="127" r="31" stroke="var(--nav-bg)" stroke-width="7" class="art-mint" fill-opacity=".72"/>
  <path d="m251 149 24 24" stroke="var(--nav-bg)" stroke-width="13"/>
  <path d="m254 152 21 21" stroke="var(--brand-primary)" stroke-width="9"/>
  <path d="M222 110q-10 4-11 13" stroke="white" stroke-width="4"/>`,
 year:`<g transform="rotate(8 155 108)">
   <rect x="101" y="46" width="136" height="128" rx="14" class="art-gold"/>
   <path d="M162 46v128" stroke="var(--nav-bg)" opacity=".15" stroke-width="2"/>
  </g>
  <g transform="rotate(-6 150 106)">
   <rect x="76" y="41" width="147" height="131" rx="14" class="art-paper"/>
   <path d="M76 56q0-15 15-15h117q15 0 15 15v20H76z" class="art-gold"/>
   <path d="M109 31v21m80-21v21" stroke="var(--nav-bg)" stroke-width="8"/>
   <g class="art-teal" opacity=".72">
    ${Array.from({length:15},(_,i)=>`<rect x="${96+(i%5)*23}" y="${91+Math.floor(i/5)*23}" width="13" height="12" rx="3"/>`).join('')}
   </g>
   <rect x="116" y="111" width="19" height="18" rx="5" class="art-gold"/>
  </g>${check}`,
 expense:`<g transform="rotate(-10 150 113)">
   <rect x="59" y="62" width="175" height="102" rx="14" class="art-gold"/>
   <path d="M59 83h175v17H59z" class="art-teal"/>
   <rect x="74" y="119" width="24" height="16" rx="4" class="art-paper"/>
  </g>
  <path d="M102 32l10 7 11-7 11 7 11-7 11 7 11-7 11 7 11-7 11 7 11-7v142l-11-7-11 7-11-7-11 7-11-7-11 7-11-7-11 7-11-7-10 7Z" class="art-paper"/>
  <path d="M123 59h42m-42 19h27m29 0h12m-68 15h34m22 0h12m-68 15h23" stroke="var(--nav-hover)" stroke-width="5" opacity=".75"/>
  <path d="M120 124h60" stroke="var(--nav-bg)" stroke-width="3" stroke-dasharray="3 7"/>
  <path d="M123 142h36" stroke="var(--brand-primary)" stroke-width="7"/>
  <circle cx="223" cy="140" r="39" class="art-gold" stroke="var(--nav-bg)" stroke-width="6"/>
  <circle cx="223" cy="140" r="29" stroke="var(--nav-ink)" stroke-width="3"/>
  <path d="M234 124c-24-9-27 41 0 32m-27-20h21m-21 8h19" stroke="var(--nav-bg)" stroke-width="5"/>`,
 question:`${folder}${paper}
  <path d="M149 80a35 35 0 1 0 35 35h-35Z" class="art-teal"/>
  <path d="M155 74v35h35a35 35 0 0 0-35-35Z" class="art-gold"/>
  <path d="m149 115-35 5a35 35 0 0 0 18 26Z" class="art-mint"/>
  <path d="M200 84h24m-24 13h16" stroke="var(--nav-hover)" stroke-width="5" opacity=".65"/>
  <path d="M197 143a34 34 0 1 1 19 31l-23 6 9-19q-5-7-5-18Z" class="art-mint" stroke="var(--nav-bg)" stroke-width="6"/>
  <path d="M221 135c0-15 23-14 21-1-1 7-11 7-11 14" stroke="var(--nav-bg)" stroke-width="6"/>
  <circle cx="231" cy="159" r="3.5" fill="var(--nav-bg)"/>`,
 review:`<g transform="rotate(-6 147 106)">
   <rect x="81" y="33" width="139" height="144" rx="13" class="art-gold"/>
   <rect x="92" y="44" width="117" height="122" rx="7" class="art-paper"/>
   <rect x="120" y="25" width="61" height="28" rx="8" class="art-teal"/>
   <path d="M135 37h30" stroke="var(--nav-mint)" stroke-width="5"/>
   <path d="M133 79h53m-53 28h45m-45 28h25" stroke="var(--nav-hover)" stroke-width="5" opacity=".65"/>
   <path d="m105 77 5 5 11-13m-16 36 5 5 11-13" stroke="var(--nav-hover)" stroke-width="5"/>
   <rect x="105" y="128" width="14" height="14" rx="3" class="art-mint"/>
  </g>
  <g transform="rotate(37 221 127)" stroke="var(--nav-bg)" stroke-width="5">
   <path d="M207 80q0-7 7-7h14q7 0 7 7v76l-14 24-14-24Z" class="art-gold"/>
   <path d="M207 93V80q0-7 7-7h14q7 0 7 7v13Z" class="art-mint"/>
   <path d="M207 156h28l-14 24Z" class="art-paper"/>
  </g>`,
 meeting:`<path d="M157 128v35m-39 15 39-22 39 22" stroke="var(--brand-primary)" stroke-width="8"/>
  <rect x="74" y="46" width="166" height="90" rx="8" class="art-paper"/>
  <rect x="64" y="37" width="186" height="14" rx="7" class="art-gold"/>
  <path d="M89 118h132" stroke="var(--nav-mint)" stroke-width="5"/>
  <path d="m99 101 32-24 34 15 41-26m-19 0h19v18" stroke="var(--nav-hover)" stroke-width="6"/>
  <circle cx="89" cy="127" r="18" class="art-mint" stroke="var(--nav-bg)" stroke-width="5"/>
  <circle cx="226" cy="127" r="18" class="art-mint" stroke="var(--nav-bg)" stroke-width="5"/>
  <path d="M59 174v-8c0-27 60-27 60 0v8ZM196 174v-8c0-27 60-27 60 0v8Z" stroke="var(--nav-bg)" stroke-width="5" class="art-mint"/>`,
 action:`${folder}${paper}
  <path d="M139 70v88m52-88v80" stroke="var(--nav-mint)" stroke-width="3"/>
  <path d="M101 74h24m22 0h34m21 0h25" stroke="var(--nav-hover)" stroke-width="5" opacity=".7"/>
  <rect x="99" y="90" width="30" height="33" rx="5" class="art-gold"/>
  <rect x="99" y="130" width="30" height="23" rx="5" class="art-mint"/>
  <rect x="148" y="90" width="33" height="48" rx="5" class="art-teal"/>
  <rect x="201" y="90" width="30" height="27" rx="5" class="art-mint"/>
  <path d="M156 101h17m-17 10h10" stroke="var(--nav-ink)" stroke-width="3.5"/>
  <path d="M107 101h13m-13 9h8" stroke="var(--nav-bg)" stroke-width="3" opacity=".65"/>${check}`,
 document:`<path d="M61 159V70q0-12 12-12h57l19 17h82q12 0 12 12v72Z" class="art-gold"/>
  <rect x="91" y="44" width="113" height="126" rx="9" class="art-mint" transform="rotate(-10 147 107)"/>
  <g transform="rotate(6 173 98)">
   <path d="M118 160V41q0-10 10-10h78l24 24v105Z" class="art-paper"/>
   <path d="M206 31v17q0 7 7 7h17" class="art-mint"/>
   <path d="M135 54h35m-35 16h74m-74 15h55" stroke="var(--nav-hover)" stroke-width="5" opacity=".7"/>
  </g>
  <path d="M60 162 48 110q-2-10 9-10h80l14 12h92l-1 48q0 14-14 14H76q-13 0-16-12Z" class="art-gold" stroke="var(--nav-bg)" stroke-width="5"/>
  <rect x="82" y="122" width="64" height="28" rx="5" class="art-paper"/>
  <path d="M94 136h40" stroke="var(--nav-hover)" stroke-width="5"/>
  <g transform="translate(220 130) rotate(224)">
   <path d="${clip}" stroke="var(--nav-bg)" stroke-width="10"/>
   <path d="${clip}" stroke="var(--nav-mint)" stroke-width="5"/>
  </g>`,
 syndic:`<rect x="59" y="77" width="162" height="99" rx="14" class="art-paper"/>
  <path d="M64 171l64-52h24l64 52q-3 5-11 5H75q-8 0-11-5Z" class="art-gold"/>
  <path d="m62 84 70 50q8 6 16 0l70-50" stroke="var(--nav-bg)" stroke-width="6"/>
  <path d="M63 84q4-7 11-7h132q7 0 11 7l-69 48q-8 6-16 0Z" class="art-gold"/>
  <path d="M143 37h98q18 0 18 18v41q0 17-17 17h-57l-26 20 3-20h-19q-17 0-17-17V54q0-17 17-17Z" class="art-mint" stroke="var(--nav-bg)" stroke-width="6"/>
  <path d="M151 64h81m-81 19h53" stroke="var(--nav-hover)" stroke-width="6"/>
  <path d="m88 39 10 14m-32 1 16 9" stroke="var(--brand-primary)" stroke-width="6"/>`,
 assembly:`<path d="M75 115h166v47q0 13-13 13H88q-13 0-13-13Z" class="art-paper"/>
  <path d="M64 112 86 82h143l23 30v10H64Z" class="art-gold"/>
  <path d="M64 116h188" stroke="var(--nav-bg)" stroke-width="5" opacity=".35"/>
  <path d="M102 97h112" stroke="var(--nav-bg)" stroke-width="9"/>
  <path d="m109 91 15-65 86 20-12 49h-74Z" class="art-paper" stroke="var(--nav-bg)" stroke-width="5"/>
  <path d="m140 59 12 17 30-22" stroke="var(--nav-hover)" stroke-width="8"/>
  <path d="M113 140h90m-71 16h52" stroke="var(--nav-mint)" stroke-width="7"/>
  <path d="m88 46 12 12m-25 7 12 4m150-17-10 12" stroke="var(--nav-mint)" stroke-width="5"/>`,
 history:`<g transform="rotate(-8 144 106)">
   <rect x="75" y="34" width="147" height="144" rx="15" class="art-gold"/>
   <path d="M222 151H93c-17 0-17 21 0 21h129Z" class="art-paper"/>
   <path d="M211 162H94" stroke="var(--nav-mint)" stroke-width="3"/>
   <path d="M98 34v115" stroke="var(--nav-hover)" stroke-width="5" opacity=".55"/>
   <rect x="117" y="59" width="82" height="55" rx="7" class="art-paper"/>
   <path d="M131 76h52m-52 18h31" stroke="var(--nav-hover)" stroke-width="5" opacity=".7"/>
   <path d="M112 156h18v33l-9-8-9 8Z" class="art-teal"/>
  </g>
  <circle cx="217" cy="134" r="44" class="art-mint" stroke="var(--nav-bg)" stroke-width="6"/>
  <circle cx="217" cy="134" r="34" stroke="var(--nav-ink)" stroke-width="4"/>
  <path d="M217 111v23l16 10" stroke="var(--nav-bg)" stroke-width="6"/>`,
 access:`<rect x="72" y="46" width="158" height="119" rx="14" class="art-gold" transform="rotate(-8 151 105)"/>
  <rect x="81" y="49" width="157" height="119" rx="12" class="art-paper"/>
  <circle cx="130" cy="106" r="36" class="art-mint"/>
  <circle cx="130" cy="96" r="12" class="art-teal"/>
  <path d="M108 121a23 19 0 0 1 44 0q-22 20-44 0Z" class="art-teal"/>
  <path d="M180 87h39m-39 16h26" stroke="var(--nav-hover)" opacity=".74" stroke-width="6"/>
  <path d="M218 111l34 13v15q0 26-34 41-34-15-34-41v-15Z" class="art-mint" stroke="var(--nav-bg)" stroke-width="6"/>
  <path d="m205 143 9 9 18-21" stroke="var(--nav-bg)" stroke-width="6"/>`,
 password:`<path d="M116 94V73a41 41 0 0 1 82 0v21" stroke="var(--nav-mint)" stroke-width="16"/>
  <rect x="83" y="82" width="147" height="96" rx="17" class="art-gold"/>
  <rect x="92" y="82" width="138" height="87" rx="15" class="art-paper"/>
  <path d="M154 131a15 15 0 1 1 12 0l4 15h-20Z" class="art-teal"/>
  <circle cx="221" cy="152" r="31" class="art-mint" stroke="var(--nav-bg)" stroke-width="6"/>
  <path d="m207 152 10 10 19-21" stroke="var(--nav-bg)" stroke-width="6"/>`,
 admin:`${folder}${paper}
  <path d="M107 83h114m-114 29h91m-91 29h65" stroke="var(--nav-hover)" stroke-width="6" opacity=".75"/>
  <g class="art-gold" stroke="var(--nav-bg)" stroke-width="4">
   <circle cx="137" cy="83" r="9"/><circle cx="170" cy="112" r="9"/><circle cx="122" cy="141" r="9"/>
  </g>
  <g transform="translate(225 139)" fill="var(--nav-bg)">
   ${[0,45,90,135].map(angle=>`<rect x="-10" y="-45" width="20" height="90" rx="5" transform="rotate(${angle})"/>`).join('')}
   <circle r="37"/>
   <circle r="30" class="art-mint"/>
   <circle r="15" class="art-paper" stroke="var(--nav-bg)" stroke-width="6"/>
  </g>`
}

export function bannerArt(kind){
 if(!Object.hasOwn(drawings,kind))return ''
 // Écarter les deux petites étoiles quand le motif dépasse le disque central.
 const stars=['home','meeting','syndic','document','expense','work','saving'].includes(kind)
  ?'M256 33h12m-6-6v12M38 155h10m-5-5v10':'M236 36h12m-6-6v12M59 155h10m-5-5v10'
 return `<svg class="banner-art" data-illustration="${kind}" viewBox="0 0 310 204" aria-hidden="true" focusable="false">
  <circle cx="158" cy="104" r="95" fill="currentColor" opacity=".12"/>
  <circle cx="158" cy="104" r="80" stroke="currentColor" opacity=".22"/>
  <path d="M37 69h18m-9-9v18${stars}" stroke="currentColor" opacity=".75" stroke-width="3"/>
  ${drawings[kind]}
 </svg>`
}

export function guideBand(kind,title,help,actions='',period=''){
 return `<div class="illustrated-band guide-band">
  <div>${period?`<div class="band-period">${icon('year')} ${esc(period)}</div>`:''}
   <h2>${esc(title)}</h2><p>${esc(help)}</p>
   ${actions?`<div class="actions">${actions}</div>`:''}
  </div>${bannerArt(kind)}
 </div>`
}
