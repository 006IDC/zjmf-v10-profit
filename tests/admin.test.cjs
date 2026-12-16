const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),vm=require('node:vm');
const source=fs.readFileSync(__dirname+'/../public/plugins/addon/six_profit/template/admin/js/six_profit.js','utf8');
function mount(Axios={}){
  let instance;
  function Vue(o){
    Object.assign(this,o.data()); this.$mount=()=>{instance=this;};
    for(const [k,fn] of Object.entries(o.methods))this[k]=fn.bind(this);
  }
  const window={};
  vm.runInNewContext(source,{window,Vue,Axios,comConfig:{},comPagination:{},document:{getElementById:()=>({})},URLSearchParams});
  window.onload();return instance;
}

for(const [method,prop] of [['loadOverview','days'],['loadAccounts','accounts'],['loadRules','rules'],['loadOrders','orders']]){
 test(method+' 快速切换筛选时仅展示最后一次查询',async()=>{
   const v=mount();v.canReport=v.canAccounts=true;
   let resolve;v.api=()=>new Promise(r=>{resolve=r});
   v[prop]=[0];const first=v[method]();assert.equal(v[prop].length,0);
   v.api=async()=>({days:[2],list:[2],count:1});await v[method]();
   resolve({days:[1],list:[1],count:1});await first;assert.equal(v[prop][0],2);
 });
}

test('保留 V10 拒绝响应里的 Excel 错行提示',async()=>{
 const v=mount({post:async()=>{throw {data:{status:400,msg:'第 5 行，项目不属于该商品'}};}});
 await assert.rejects(v.api('importCosts',{}),/第 5 行/);
});
test('商品选择改变时旧选项不回填',async()=>{
 const v=mount();let resolve;
 v.api=()=>new Promise(r=>{resolve=r});
 const a=v.loadOptions([3]);await v.loadOptions([3,4]);
 resolve({list:[{key:'qty.1'}]});await a;
 assert.equal(v.optionList.length,1);assert.equal(v.optionList[0].key,'base');
 assert.equal(v.ruleForm.option_key,'base');assert.equal(v.optionLoading,false);
});
