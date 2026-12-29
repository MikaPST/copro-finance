// Le tableau interne et les vues publiques partagent le même en-tête, sans accès à la session.
const marks=[
 '<rect x="4" y="5" width="16" height="16" rx="3"/><path d="M8 3v4m8-4v4M4 10h16m-12 5h4"/>',
 '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
 '<path d="M5 12l5 5L20 6" stroke-width="2.6"/>'
]

export function taskBanner(escapedTitle,column){
 return `<div class="task-banner">
   <h3>${escapedTitle}</h3>
   <svg class="task-banner-wave" aria-hidden="true" viewBox="0 0 245 65">
    <path d="M0 65C109 62 176 7 245 27V65Z" fill="#ffffff0e"/>
    <path d="M86 65C143 57 195 33 245 44V65Z" fill="#ffffff14"/>
    <circle cx="214" cy="33" r="49" fill="#ffffff07"/>
    <circle cx="214" cy="33" r="40" fill="none" stroke="#ffffff1f" stroke-width="1"/>
   </svg>
   <span class="task-banner-mark" aria-hidden="true"><svg viewBox="0 0 24 24">${marks[column]}</svg></span>
  </div>`
}
