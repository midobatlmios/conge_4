import{K as r,j as e}from"./app-nsP-pKjj.js";import{c as t}from"./utils-jAU0Cazi.js";import{c as a}from"./createLucideIcon-Bq3gKKGU.js";const c={name:null,color:"#C71618",initials:"",logo:null};function s(){return r().props.brand??c}/**
 * @license lucide-react v0.475.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const i=[["path",{d:"M8 2v4",key:"1cmpym"}],["path",{d:"M16 2v4",key:"4m81vk"}],["rect",{width:"18",height:"18",x:"3",y:"4",rx:"2",key:"1hopcy"}],["path",{d:"M3 10h18",key:"8toen8"}],["path",{d:"m9 16 2 2 4-4",key:"19s6y9"}]],l=a("CalendarCheck",i);function p({className:n}){const o=s();return o.logo?e.jsx("img",{src:o.logo,alt:o.name?`Logo ${o.name}`:"Logo",className:t("object-contain",n)}):e.jsx("span",{"aria-hidden":"true",className:t("flex shrink-0 items-center justify-center rounded-lg font-bold text-white",n),style:{backgroundColor:o.color},children:o.initials||e.jsx(l,{className:"h-1/2 w-1/2"})})}export{p as A,s as u};
