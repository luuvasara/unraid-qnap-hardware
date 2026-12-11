// qnaphw-charts.js (the History tab) in jsdom with a fetch answered by hand: the answers of requests that were replaced by a
// newer one (another range chosen, or the 60 s refresh) must not change the page, whichever order they arrive in.
// Run: node tests/charts-test.js   (needs jsdom: NODE_PATH of the test image)
'use strict';
const fs = require('fs'), path = require('path');
let JSDOM; try { ({ JSDOM } = require('jsdom')); } catch (e) { console.log('FAIL charts: jsdom is not installed (' + e.message + ')'); process.exit(1); }
const SRC = fs.readFileSync(path.join(__dirname, '..', 'src/usr/local/emhttp/plugins/qnap-hardware/js/qnaphw-charts.js'), 'utf8');
let fail = 0; const ok = (m) => console.log('ok   ' + m), bad = (m) => { console.log('FAIL ' + m); fail = 1; };
const body = (n) => ({ ok: true, json: () => Promise.resolve({ ok: true, now: 2e9, range: n === 60 ? 3600 : 86400, units: [{ unit: '1', name: 'U', t: Array.from({ length: n }, (_, i) => i), series: [{ label: 'HDD1', v: Array(n).fill(30), standby: Array(n).fill(false) }] }] }) });
const tick = () => new Promise((r) => setTimeout(r, 15));
async function run(answers) {  // answers: list of [request index, 'ok'|'fail'], request 0 = 24 h, request 1 = 1 h
  const dom = new JSDOM('<div id="qhw-history" data-endpoint="/h"><input type="radio" name="qhw-range" value="3600"><input type="radio" name="qhw-range" value="86400" checked><p data-qhw="msg"></p><div data-qhw="charts"></div></div>', { runScripts: 'outside-only' });
  const w = dom.window, pending = [], plots = [];
  w.fetch = () => new Promise((res, rej) => pending.push({ res, rej }));
  w.uPlot = function (o, data) { plots.push(data[0].length); this.destroy = () => {}; };
  w.URLSearchParams = URLSearchParams; w.setInterval = () => 0;
  w.eval(SRC);
  const r = w.document.querySelector('input[value="3600"]'); r.checked = true; r.dispatchEvent(new w.Event('change'));
  if (pending.length !== 2) throw new Error('expected 2 requests, saw ' + pending.length);
  for (const [i, how] of answers) { if (how === 'ok') pending[i].res(body(i === 0 ? 1440 : 60)); else pending[i].res({ ok: false, status: 500 }); await tick(); }
  return { last: plots[plots.length - 1], msg: w.document.querySelector('[data-qhw=msg]').textContent };
}
(async () => {
  let r = await run([[0, 'ok'], [1, 'ok']]);  r.last === 60 ? ok('charts: 24 h answered first, 1 h last: the 1 h graph stays') : bad('charts: 24 h then 1 h ends with ' + r.last + ' samples');
  r = await run([[1, 'ok'], [0, 'ok']]);      r.last === 60 ? ok('charts: 1 h answered first, the late 24 h answer is ignored') : bad('charts: late 24 h answer replaced the 1 h graph (' + r.last + ' samples)');
  r = await run([[1, 'ok'], [0, 'fail']]);    (r.last === 60 && r.msg === '') ? ok('charts: a late failure of the old request does not overwrite the new success') : bad('charts: late failure shown over the 1 h graph: "' + r.msg + '"');
  r = await run([[0, 'fail'], [1, 'ok']]);    (r.last === 60 && r.msg === '') ? ok('charts: an early failure of the old request leaves the new graph') : bad('charts: early failure: "' + r.msg + '"');
  process.exit(fail);
})();
