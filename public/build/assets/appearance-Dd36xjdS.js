import{k as d,t,j as e,L as h}from"./app-BiAABBRI.js";import{c as o}from"./utils-jAU0Cazi.js";import{c as r}from"./createLucideIcon-Ckus-OhQ.js";import{S as x,H as u}from"./layout-BX7UuSXf.js";import{A as y}from"./app-layout-BBhWrHz7.js";import"./button-C1X85FYo.js";import"./index-DZ3ZOIvQ.js";import"./label-C12NR8Fz.js";import"./index-BoZ5xZQY.js";import"./app-logo-icon-C6BsXrEN.js";import"./app-toaster-0SoL7W0U.js";import"./confirm-dialog-CTKHpRRf.js";import"./index-M8hm1GwF.js";import"./x-Dgw287RG.js";import"./textarea-CYxoYvGG.js";import"./demo-banner-maKIOXGn.js";import"./language-switcher-CJyUPz8s.js";import"./index-C1H5wiQl.js";import"./check-Bt1eRraI.js";import"./briefcase-cyKK_o_8.js";import"./wallet-BduRxmnv.js";import"./building-2-S0Jpecbd.js";import"./shield-check-DrkioVh7.js";/**
 * @license lucide-react v0.475.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const k=[["rect",{width:"20",height:"14",x:"2",y:"3",rx:"2",key:"48i651"}],["line",{x1:"8",x2:"16",y1:"21",y2:"21",key:"1svkeh"}],["line",{x1:"12",x2:"12",y1:"17",y2:"21",key:"vw1qmm"}]],b=r("Monitor",k);/**
 * @license lucide-react v0.475.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const g=[["path",{d:"M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z",key:"a7tn18"}]],j=r("Moon",g);/**
 * @license lucide-react v0.475.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const f=[["circle",{cx:"12",cy:"12",r:"4",key:"4exip2"}],["path",{d:"M12 2v2",key:"tus03m"}],["path",{d:"M12 20v2",key:"1lh1kg"}],["path",{d:"m4.93 4.93 1.41 1.41",key:"149t6j"}],["path",{d:"m17.66 17.66 1.41 1.41",key:"ptbguv"}],["path",{d:"M2 12h2",key:"1t8f8n"}],["path",{d:"M20 12h2",key:"1q8mjw"}],["path",{d:"m6.34 17.66-1.41 1.41",key:"1m8zz5"}],["path",{d:"m19.07 4.93-1.41 1.41",key:"1shlcs"}]],v=r("Sun",f);function M({className:n="",...s}){const{appearance:p,updateAppearance:i}=d(),c=[{value:"light",icon:v,label:t("Clair")},{value:"dark",icon:j,label:t("Sombre")},{value:"system",icon:b,label:t("Système")}];return e.jsx("div",{className:o("inline-flex gap-1 rounded-lg bg-neutral-100 p-1 dark:bg-neutral-800",n),...s,children:c.map(({value:a,icon:m,label:l})=>e.jsxs("button",{onClick:()=>i(a),className:o("flex items-center rounded-md px-3.5 py-1.5 transition-colors",p===a?"bg-white shadow-xs dark:bg-neutral-700 dark:text-neutral-100":"text-neutral-500 hover:bg-neutral-200/60 hover:text-black dark:text-neutral-400 dark:hover:bg-neutral-700/60"),children:[e.jsx(m,{className:"-ms-1 h-4 w-4"}),e.jsx("span",{className:"ms-1.5 text-sm",children:l})]},a))})}const N=[{title:"Paramètres d'apparence",href:"/settings/appearance"}];function Q(){return e.jsxs(y,{breadcrumbs:N,children:[e.jsx(h,{title:t("Paramètres d'apparence")}),e.jsx(x,{children:e.jsxs("div",{className:"space-y-6",children:[e.jsx(u,{title:t("Paramètres d'apparence"),description:t("Mettez à jour les paramètres d'apparence de votre compte")}),e.jsx(M,{})]})})]})}export{Q as default};
