// Self-check of the key layout in overlay.js (default places, dragging, 1-8 row/column, saved layout): node mobile/tests/overlay-layout.test.js
const fs=require('fs'), assert=require('assert');
function el(tag){const e={tag,style:{setProperty(k,v){this[k]=v},getPropertyValue(k){return this[k]}},children:[],cls:new Set(),L:{},
 classList:{contains(c){return (e.className||'').split(' ').includes(c)||e.cls.has(c)},add(c){e.cls.add(c)},remove(c){e.cls.delete(c)},toggle(c,on){on===undefined?(e.cls.has(c)?e.cls.delete(c):e.cls.add(c)):(on?e.cls.add(c):e.cls.delete(c))}},
 appendChild(c){c.parentNode=this;this.children.push(c)},addEventListener(t,f){(this.L[t]=this.L[t]||[]).push(f)},setPointerCapture(){},querySelector(){return null},querySelectorAll(){return []}};return e;}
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
assert(out.vertical===true && Object.keys(out.keys).length===18 && out.keys.z && !out.keys.v);
// a group's size: the arrows spread about their centre, the actions keep their places
const mid=b=>px(b)[0], g0=mid(k('right'))-mid(k('left')), c1=(mid(k('right'))+mid(k('left')))/2, f0=px(k('f'));
window.__gunny.setSize('dpad',1.5); window.__gunny.setSize('act',1.3);
assert(Math.abs((mid(k('right'))-mid(k('left')))-g0*1.5)<=2 && mid(k('left'))>=16);  // at the left edge: grows inward
window.__gunny.setSize('dpad',1); window.__gunny.setSize('dpad',1.5);  // the arrows are no longer at the edge now
assert(Math.abs((mid(k('right'))-mid(k('left')))-g0*1.5)<=2);
assert.deepStrictEqual(px(k('f')),f0); assert.strictEqual(pad.style['--sd'],'1.5');
const out2=JSON.parse(Buffer.from(window.__gunny.layout(),'base64').toString());
assert(out2.sizes.dpad===1.5 && out2.sizes.act===1.3 && out2.sizes.nums===1);
window.__gunny.configure({scale:1,layout:out2}); assert.strictEqual(pad.style['--sa'],'1.3');
// saved layout comes back after configure
window.__gunny.configure({scale:1,layout:out}); assert(px(k('d1'))[0]===px(k('d8'))[0]); assert(!pad.cls.has('edit'));
window.__gunny.resetLayout(); assert(px(k('d1'))[1]===px(k('d8'))[1] && pad.style['--sd']==='1');
console.log('all ok');
