// Lightweight DOM simulation for the login modal's JS. Run with: node tests/auth-modal.test.cjs
// This tests the controller logic, not browser rendering or native dialog behavior.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
class Element {
    constructor(data = {}) { this.dataset = data; this.events = {}; this.attrs = {}; this.hidden = false; this.value = ''; this.type = 'password'; this.validity = ''; this.icon = {className:'bi bi-eye'}; }
    addEventListener(type, fn) { (this.events[type] ??= []).push(fn); }
    emit(type, extra = {}) { const evt = {target:this, prevented:false, preventDefault(){ this.prevented = true; }, ...extra}; for (const f of this.events[type] ?? []) f(evt); return evt; }
    setAttribute(k,v) { this.attrs[k] = v; }
    querySelector() { return this.icon; }
    focus() { this.focused = true; }
    getClientRects() { return [{}]; }
}
const ids = Object.fromEntries(['authDialog','demoLogin','auth-result','demo-login-email','demo-login-password'].map(id=>[id,new Element()]));
const triggers = [new Element(), new Element()];
const toggles = [new Element({passwordTarget:'demo-login-password'})];
const close = new Element();
const dialog = ids.authDialog; dialog.open = false;
dialog.querySelector = s=>s==='[data-auth-close]'?close:null;
dialog.querySelectorAll = s=>s==='[data-password-target]'?toggles:[];
dialog.showModal = ()=>{dialog.open=true;}; dialog.close=()=>{dialog.open=false;dialog.emit('close');};
dialog.getBoundingClientRect=()=>({left:30,right:500,top:30,bottom:500});
ids.demoLogin.reset = ()=>['demo-login-email','demo-login-password'].forEach(id=>{ids[id].value='';});
ids.demoLogin.reportValidity = ()=>ids['demo-login-email'].value.includes('@')&&ids['demo-login-password'].value!=='';
const bodyClasses = new Set();
const document = {
    getElementById:id=>ids[id]??null,
    querySelectorAll:s=>s==='[data-auth-open]'?triggers:[],
    body:{classList:{add:x=>bodyClasses.add(x),remove:x=>bodyClasses.delete(x)}}
};
vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../public/js/auth-modal.js'),'utf8'),{document,window:{}});
triggers[0].emit('click'); assert(dialog.open); assert(bodyClasses.has('auth-dialog-open')); assert(ids['demo-login-email'].focused);
ids['demo-login-email'].value='client@intervenio.test';
ids['demo-login-password'].value='demo-password';
toggles[0].emit('click'); assert.equal(ids['demo-login-password'].type,'text');
toggles[0].emit('click'); assert.equal(ids['demo-login-password'].type,'password');
assert(ids.demoLogin.emit('submit').prevented);
assert.match(ids['auth-result'].textContent,/Aucun compte n’a été authentifié/);
assert.equal(ids['demo-login-password'].value,'');
close.emit('click'); assert(!dialog.open); assert(!bodyClasses.has('auth-dialog-open')); assert(triggers[0].focused);
assert.equal(ids['demo-login-email'].value,'');
triggers[1].emit('click'); assert(dialog.open&&ids['demo-login-email'].focused);
dialog.emit('click',{target:dialog,clientX:1,clientY:1}); assert(!dialog.open&&triggers[1].focused);
console.log('OK — ouverture, validation, visibilité du mot de passe, fermeture, focus et effacement des champs (DOM simulé).');
