// Self-check of the key layout in overlay.js (default places, dragging, 1-8 row/column, saved layout): node mobile/tests/overlay-layout.test.js
const fs=require('fs'), assert=require('assert');
function el(tag){const e={tag,style:{setProperty(k,v){this[k]=v},getPropertyValue(k){return this[k]}},children:[],cls:new Set(),L:{},
 classList:{add(c){e.cls.add(c)},remove(c){e.cls.delete(c)},toggle(c,on){on===undefined?(e.cls.has(c)?e.cls.delete(c):e.cls.add(c)):(on?e.cls.add(c):e.cls.delete(c))}},
 appendChild(c){this.children.push(c)},addEventListener(t,f){(this.L[t]=this.L[t]||[]).push(f)},setPointerCapture(){},querySelector(){return null},querySelectorAll(){return []}};return e;}
const document=el('doc');document.head=el('head');document.body=el('body');document.createElement=el;document.addEventListener=()=>{};
const window={innerWidth:800,innerHeight:400,addEventListener(){},__gunnyCfg:{scale:1}};
global.window=window;global.document=document;global.navigator={};global.btoa=s=>Buffer.from(s).toString('base64');global.setInterval=()=>0;
eval(fs.readFileSync(require('path').join(__dirname,'../GunnyApp/Resources/Raw/overlay.js'),'utf8'));
const pad=document.body.children[0];const keys=[].concat(...pad.children.map(g=>g.children));
const k=id=>keys.find(b=>b.__id===id), px=b=>[parseInt(b.style.left),parseInt(b.style.top)];
const s=parseFloat(pad.style['--s']); assert(Math.abs(s-400/480*1.2)<1e-9, String(s));
// defaults: arrows bottom-left, BAN bottom-right, 1-8 row centred at top
assert(px(k('left'))[0]<100 && px(k('left'))[1]>300); assert(px(k('space'))[0]>700);
assert(px(k('d4'))[0]<400 && px(k('d5'))[0]>400 && px(k('d1'))[1]===px(k('d8'))[1]);
const ev=(x,y)=>({clientX:x,clientY:y,pointerId:1,preventDefault(){},stopPropagation(){}});
window.__gunny.edit(true);
// drag the arrows far left/down: the group stops at the edge and keeps its shape
const gap=px(k('right'))[0]-px(k('left'))[0];
k('up').L.pointerdown[0](ev(100,100)); k('up').L.pointermove[0](ev(-500,900)); k('up').L.pointerup[0](ev(-500,900));
assert.strictEqual(px(k('right'))[0]-px(k('left'))[0],gap); assert(px(k('left'))[0]>=16);
// an action key moves alone
const c0=px(k('c')); k('f').L.pointerdown[0](ev(0,0)); k('f').L.pointermove[0](ev(-50,-50)); k('f').L.pointerup[0](ev(0,0));
assert.deepStrictEqual(px(k('c')),c0);
window.__gunny.rotateNums(); assert(px(k('d1'))[0]===px(k('d8'))[0] && px(k('d8'))[1]>px(k('d1'))[1]);
const out=JSON.parse(Buffer.from(window.__gunny.layout(),'base64').toString());
assert(out.vertical===true && Object.keys(out.keys).length===18);
// saved layout comes back after configure
window.__gunny.configure({scale:1,layout:out}); assert(px(k('d1'))[0]===px(k('d8'))[0]); assert(!pad.cls.has('edit'));
window.__gunny.resetLayout(); assert(px(k('d1'))[1]===px(k('d8'))[1]);
console.log('all ok');
