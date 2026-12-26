const fs=require('fs'),assert=require('node:assert/strict');
const {JSDOM}=require('C:/Users/Sobhan/node_modules/jsdom');
const source=fs.readFileSync('site/assets/js/invoice.js','utf8');
const start=source.indexOf('  function setupInvoiceHistory() {');
const end=source.indexOf('\n  if (isReadonlyInvoice) {',start);
const dom=new JSDOM('<form id="editor"><input name="subject"><table><tbody><tr><td><textarea name="description"></textarea><input name="price" value="0"></td></tr></tbody></table><button type="button" id="add">Add</button></form>',{runScripts:'outside-only'});
const w=dom.window,d=w.document;
w.eval('var editor=document.querySelector("form"),body=editor.querySelector("tbody"),shippingFixedValue="0",shippingPercentValue="0",shippingModeField=null,updateInvoiceNumber=null;function normalize(v){return v;}function applyShippingMode(){}function updateRowNumbers(){}function calculate(){}function markInvoiceChanged(){}'+source.slice(start,end)+';setupInvoiceHistory();');
const set=(name,value)=>{const e=d.querySelector('[name="'+name+'"]');e.value=value;e.dispatchEvent(new w.Event('change',{bubbles:true}));};
const undo=()=>d.querySelector('[data-invoice-undo]').click();
const redo=()=>d.querySelector('[data-invoice-redo]').click();
for(let i=1;i<=8;i++)set('subject','Step '+i);
for(let i=7;i>=0;i--){undo();assert.equal(d.querySelector('[name="subject"]').value,i?'Step '+i:'');}
for(let i=1;i<=8;i++){redo();assert.equal(d.querySelector('[name="subject"]').value,'Step '+i);}
d.querySelector('#add').addEventListener('click',()=>{const r=d.createElement('tr');r.innerHTML='<td><textarea name="added"></textarea></td>';d.querySelector('tbody').append(r);r.querySelector('textarea').focus();});
d.querySelector('#add').click();undo();
assert.ok(d.querySelector('form').contains(d.activeElement),'Focus must remain in editor after undo removes focused row');
d.activeElement.dispatchEvent(new w.KeyboardEvent('keydown',{code:'KeyY',ctrlKey:true,bubbles:true,cancelable:true}));
assert.equal(d.querySelectorAll('tr').length,2,'Ctrl+Y must restore row');
undo();set('subject','New branch');assert.equal(d.querySelector('[data-invoice-redo]').disabled,true);
dom.window.close();console.log('History tests passed: 8 undo, 8 redo, focused-row removal, keyboard redo, branching.');
