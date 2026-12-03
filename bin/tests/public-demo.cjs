'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname,'../public/assets/suite-demo.js'),'utf8');

class Element {
  constructor(id) {
    this.id = id;
    this.dataset = {};
    this.attributes = {};
    this.callbacks = {};
    this.style = {setProperty:(name,value) => {this.style[name] = value;}};
  }
  setAttribute(name,value) {this.attributes[name] = value;}
  addEventListener(name,callback) {this.callbacks[name] = callback;}
  fire(name) {this.callbacks[name]?.({});}
}

function mount(reducedMotion) {
  const items = new Map();
  const make = id => {
    const item = new Element(id);
    items.set(id,item);
    return item;
  };
  const tabs = ['remove','repair','brand'].map(mode => {
    const tab = make('demo-'+mode);
    tab.dataset.suiteDemo = mode;
    return tab;
  });
  const proof = make('proof');
  proof.isConnected = true;
  const canvas = make('ws-demo');
  canvas.dataset.demoScene = 'remove';
  canvas.closest = () => proof;
  const slider = make('demo-slider');
  const button = make('demo-playback');
  const label = make('playback-label');
  button.querySelector = () => label;
  const dialog = make('creator-dialog');
  make('suite-demo-note');

  const media = make('motion');
  media.matches = reducedMotion;
  const document = make('document');
  document.getElementById = id => items.get(id);
  document.querySelectorAll = selector => selector === '[data-suite-demo]' ? tabs : [];
  const frames = new Map();
  const observers = new Map();
  let nextFrame = 0;
  class Observer {
    constructor(callback) {this.callback = callback;}
    observe(element) {observers.set(element,this.callback);}
  }
  vm.runInNewContext(source,{
    document,window:{matchMedia:() => media,IntersectionObserver:Observer},IntersectionObserver:Observer,
    MutationObserver:Observer,requestAnimationFrame:callback => {frames.set(++nextFrame,callback);return nextFrame;},
    cancelAnimationFrame:id => frames.delete(id)
  });

  function tick(time) {
    assert.equal(frames.size,1);
    const [id,callback] = [...frames][0];
    frames.delete(id);
    callback(time);
  }
  return {button,canvas,dialog,document,frames,label,media,proof,slider,tabs,tick,
    show:ratio => observers.get(proof)([{intersectionRatio:ratio}]),
    modal:open => {dialog.open = open;observers.get(dialog)();}
  };
}

const demo = mount(false);
assert.equal(demo.frames.size,0);
demo.show(1);
demo.tick(0);
demo.tick(1800);
assert.ok(Number(demo.slider.value) < 51);
demo.button.fire('click');
assert.equal(demo.frames.size,0);
assert.equal(demo.label.textContent,'Resume demo');
demo.button.fire('click');
demo.tick(1900);
demo.tick(4000);
assert.equal(demo.canvas.dataset.demoScene,'repair');
demo.show(0);
assert.equal(demo.frames.size,0);
demo.show(1);
demo.tick(18000);
assert.equal(demo.canvas.dataset.demoScene,'repair');
demo.modal(true);
assert.equal(demo.frames.size,0);
demo.modal(false);
demo.document.hidden = true;
demo.document.fire('visibilitychange');
assert.equal(demo.frames.size,0);
demo.document.hidden = false;
demo.document.fire('visibilitychange');
demo.tick(24000);
demo.tick(28000);
assert.equal(demo.canvas.dataset.demoScene,'brand');
demo.tick(32000);
assert.equal(demo.frames.size,0);
assert.equal(demo.label.textContent,'Replay demo');
demo.button.fire('click');
demo.tick(33000);
assert.equal(demo.canvas.dataset.demoScene,'remove');
demo.slider.value = '25';
demo.slider.fire('input');
assert.equal(demo.frames.size,0);
assert.equal(demo.canvas.style['--split'],'25%');

const manual = mount(true);
manual.show(1);
assert.equal(manual.frames.size,0);
assert.equal(manual.label.textContent,'Play demo');
manual.tabs[2].fire('click');
assert.equal(manual.canvas.dataset.demoScene,'brand');
assert.equal(manual.frames.size,0);
console.log('PASS preview scene timing, pause/resume/replay, background and modal suspension, manual comparison and reduced motion.');

