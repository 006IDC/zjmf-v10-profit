const vm=require('node:vm'),fs=require('node:fs');
let app,bad=0;
const ctx={window:{},comConfig:{},comPagination:{},document:{getElementById(){}},URLSearchParams,
  Vue:function(o){app=Object.assign(this,o.data(),o.methods,{$mount(){},$message:{error(){}}})}};
vm.runInNewContext(fs.readFileSync((process.env.SIX_PACKAGE_ROOT || __dirname+'/../public/plugins/addon/six_profit')+'/template/admin/js/six_profit.js','utf8'),ctx);
ctx.window.onload();
function check(name,ok){console.log('CHECK',name,ok?'PASS':'FAIL','visible',app.historyVisible,'amount',app.history[0]?.amount);if(!ok)bad++}
(async()=>{
 let reply; app.api=()=>new Promise(r=>{reply=r});
 const a=app.openHistory({item_id:11,order_no:111});
 app.api=async()=>({list:[{amount:'92.00'}]});
 await app.openHistory({item_id:22,order_no:222});
 check('second_result',app.history[0]?.amount==='92.00');
 reply({list:[{amount:'31.00'}]});await a;
 check('older_response',app.history[0]?.amount==='92.00');
 app.historyVisible=false;app.api=()=>new Promise(r=>{reply=r});
 const c=app.openHistory({item_id:33,order_no:333});
 app.api=async()=>{throw Error('offline')};await app.openHistory({item_id:44,order_no:444});
 reply({list:[{amount:'53.00'}]});await c;check('latest_error',!app.historyVisible);
 process.exitCode=bad;
})().catch(e=>{console.error(e);process.exitCode=10});
