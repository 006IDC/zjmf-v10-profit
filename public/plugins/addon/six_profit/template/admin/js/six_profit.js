(function (window) {
  const previousOnload = window.onload;
  window.onload = function () {
    const cols = (...rows) => rows.map(([colKey, title, width, fixed]) => ({ colKey, title, width, fixed }));
    new Vue({
      components: { comConfig, comPagination },
      data() {
        return {
          tab: "overview",
          period: [],
          products: [],
          cycles: [],
          today: "",
          currency: "¥",
          overviewSeq: 0, ordersSeq: 0, accountsSeq: 0, rulesSeq: 0,
          loading: false,
          rulesLoading: false,
          ordersLoading: false,
          accountsLoading: false,
          saving: false,
          exporting: false,
          summary: {},
          days: [],
          productTotals: [],
          rules: [],
          ruleCount: 0,
          rulePage: 1,
          ruleLimit: 20,
          orders: [],
          orderCount: 0,
          accounts: [],
          accountCount: 0,
          filter: { product_id: "", keyword: "", kind: "", state: "", page: 1, limit: 20 },
          accountFilter: { mode: "receivable", keyword: "", page: 1, limit: 20 },
          optionList: [], optionLoading: false, optionSeq: 0,
          importVisible: false, importName: "", importData: "", importResult: null, importSeq: 0,
          importBusy: false, importError: "", templateProduct: "",
          importColumns: cols(["line","行",50],["product_name","商品",145],["option_label","成本项目",175],
            ["cycle","周期",90],["new_cost","新购",80],["renew_cost","续费",80],["effective","生效日期",115]),
          ruleVisible: false,
          adjustVisible: false,
          rebateVisible: false,
          rebuildVisible: false,
          payableVisible: false,
          paymentVisible: false,
          historyVisible: false,
          historySeq: 0,
          historyTitle: "成本历史",
          ruleForm: { product_ids: [], option_key: "base", cycle: "", new_cost: "", renew_cost: "", effective: "" },
          selectedOrder: {},
          adjustForm: { amount: "", note: "" },
          rebateForm: { amount: "", date: "", note: "", token: "" },
          rebuildPreview: {},
          payableForm: { supplier: "", order_id: "", date: "", amount: "", note: "", token: "" },
          paymentForm: { id: 0, date: "", amount: "", note: "", token: "" },
          history: [],
          dayColumns: cols(
            ["date", "日期", 180],
            ["net", "净销售额", 180],
            ["cost", "直接成本", 130],
            ["profit", "已核算毛利", 150],
            ["margin", "毛利率", 120],
            ["missing", "缺成本笔数", 140],
          ),
          productColumns: cols(
            ["product_name", "商品", 260],
            ["net", "净销售额", 180],
            ["cost", "直接成本", 130],
            ["profit", "已核算毛利", 150],
            ["margin", "毛利率", 120],
            ["missing", "缺成本", 100],
            ["op", "操作", 120],
          ),
          ruleColumns: cols(
            ["id", "规则编号", 100],
            ["product_name", "商品", 200],
            ["option_label", "成本项目", 210],
            ["cycle", "计费周期", 140],
            ["amount", "新购成本", 130],
            ["renew_cost", "续费成本", 130],
            ["effective", "生效日期", 140],
            ["admin_id", "操作人", 100],
          ),
          orderColumns: cols(
            ["order_no", "订单号", 110, "left"],
            ["product_name", "商品", 175],
            ["net", "净销售额", 115],
            ["cost", "直接成本", 115],
            ["profit", "毛利", 110],
            ["margin", "毛利率", 100],
            ["client_name", "客户", 140],
            ["kind", "类型", 80],
            ["cycle", "计费周期", 100],
            ["paid_at", "支付时间", 185],
            ["sales", "成交额", 110],
            ["discount", "优惠", 100],
            ["refund", "退款", 100],
            ["returned", "采购退回", 110],
            ["source", "成本来源", 260],
            ["item_id", "订单项", 100],
            ["op", "操作", 240, "right"],
          ),
          receivableColumns: cols(
            ["order_no", "订单号", 170],
            ["client_name", "客户", 170],
            ["date", "日期", 150],
            ["amount", "待收金额", 150],
          ),
          accountColumns: cols(
            ["order_id", "关联订单", 110],
            ["supplier", "供应商", 160],
            ["note", "备注", 150],
            ["date", "到期日期", 130],
            ["amount", "金额", 130],
            ["paid", "已付", 100],
            ["balance", "未付", 100],
            ["op", "操作", 120],
          ),
          cashColumns: cols(
            ["date", "日期", 150],
            ["type", "类型", 130],
            ["order_id", "订单", 130],
            ["party", "往来方", 180],
            ["amount", "金额", 130],
            ["note", "备注", 220],
            ["admin", "经办人", 120],
          ),
          historyColumns: cols(
            ["type", "类型", 150],
            ["date", "日期", 150],
            ["amount", "金额", 130],
            ["note", "原因", 220],
            ["admin", "经办人", 120],
          ),
        };
      },
      computed: {
        canReport() {
          return this.$checkPermission("auth_six_profit_report");
        },
        canCost() {
          return this.$checkPermission("auth_six_profit_cost");
        },
        canAccounts() {
          return this.$checkPermission("auth_six_profit_accounts");
        },
        canExport() {
          return this.$checkPermission("auth_six_profit_export");
        },
      },
      methods: {
        async api(path, payload) {
          let response;
          try {
            response = payload === undefined
              ? await Axios.get("/six_profit/" + path)
              : await Axios.post("/six_profit/" + path, payload);
          } catch (e) {
            // V10 rejects the response itself for business errors (status 400).
            const body = (e && (e.data || (e.response && e.response.data))) || {};
            throw Error(body.msg || (e && e.message) || "操作失败，请重试");
          }
          const body = response.data || {};
          if (Number(body.status) !== 200) throw Error(body.msg || "操作失败");
          return body.data || {};
        },
        qs(input) {
          return new URLSearchParams(
            Object.fromEntries(
              Object.entries(input).filter(([, v]) => v !== "" && v !== null && v !== undefined),
            ),
          ).toString();
        },
        error(e) {
          this.$message.error(e && e.message ? e.message : "操作失败");
        },
        money(v) {
          return v === null || v === undefined || v === "—" ? "—" : this.currency + String(v);
        },
        validAmount(v, allowZero) {
          return /^(?:0|[1-9]\d*)(?:\.\d{1,2})?$/.test(String(v)) && (allowZero || Number(v) > 0);
        },
        periodParams() {
          return { start: (this.period || [])[0] || "", end: (this.period || [])[1] || "" };
        },
        orderParams() {
          return { ...this.periodParams(), ...this.filter };
        },
        async init() {
          try {
            const d = await this.api("setup");
            this.products = d.products || [];
            this.cycles = d.cycles || [];
            this.today = d.today || "";
            this.currency =
              { CNY: "¥", USD: "$", EUR: "€" }[d.currency] || (d.currency ? d.currency + " " : "¥");
            this.period = [d.month_start || d.today, d.today];
            this.tab = this.canReport
              ? "overview"
              : this.canCost
                ? "costs"
                : this.canAccounts
                  ? "accounts"
                  : "";
            if (this.tab) this.changeTab(this.tab);
          } catch (e) {
            this.error(e);
          }
        },
        changeTab(v) {
          if (v === "overview") this.loadOverview();
          if (v === "costs") this.loadRules();
          if (v === "orders") this.loadOrders();
          if (v === "accounts" && this.canAccounts) this.loadAccounts();
        },
        reload() {
          this.loadOverview();
        },
        async loadOverview() {
          if (!this.canReport) return;
          const request=++this.overviewSeq;
          this.summary={}; this.days=[]; this.productTotals=[];
          this.loading = true;
          try {
            const d = await this.api(
              "overview?" + this.qs({ ...this.periodParams(), product_id: this.filter.product_id }),
            );
            if(request!==this.overviewSeq)return;
            this.summary = d.summary || {};
            this.days = d.days || [];
            this.productTotals = d.products || [];
          } catch (e) {
            if(request===this.overviewSeq)this.error(e);
          } finally {
            if(request===this.overviewSeq)this.loading = false;
          }
        },
        goOrders(state) {
          this.filter.keyword = "";
          this.filter.kind = "";
          this.filter.state = state;
          this.filter.page = 1;
          this.tab = "orders";
          this.loadOrders();
        },
        goProduct(row) {
          this.filter.product_id = row.product_id;
          this.goOrders("");
        },
        async loadRules() {
          const request=++this.rulesSeq;
          this.rules=[]; this.ruleCount=0;
          this.rulesLoading = true;
          try {
            const d = await this.api("rules?" + this.qs({ page: this.rulePage, limit: this.ruleLimit }));
            if(request!==this.rulesSeq)return;
            this.rules = d.list || [];
            this.ruleCount = Number(d.count || 0);
          } catch (e) {
            if(request===this.rulesSeq)this.error(e);
          } finally {
            if(request===this.rulesSeq)this.rulesLoading = false;
          }
        },
        changeRulePage(e) {
          this.rulePage = e.current;
          this.ruleLimit = e.pageSize;
          this.loadRules();
        },
        openRule() {
          if (!this.canCost) return;
          this.ruleForm = { product_ids: [], option_key: "base", cycle: "", new_cost: "", renew_cost: "", effective: this.today };
          this.loadOptions([]);
          this.ruleVisible = true;
        },
        async loadOptions(ids) {
          const seq=++this.optionSeq;
          this.ruleForm.option_key="base";
          this.optionLoading=false;
          this.optionList=[{key:"base",label:"商品基础成本"}];
          if (ids.length!==1) return;
          this.optionLoading=true;
          try {
            const d=await this.api("options?product_id="+encodeURIComponent(ids[0]));
            if(seq===this.optionSeq) this.optionList=d.list;
          } catch(e) {
            if(seq===this.optionSeq){ this.optionList=[]; this.error(e); }
          } finally {
            if(seq===this.optionSeq) this.optionLoading=false;
          }
        },
        openImport() {
          if (!this.canCost || this.importBusy) return;
          this.importSeq++;
          this.importName=this.importData=this.importError=this.templateProduct="";
          this.importResult=null;
          this.importVisible=true;
        },
        async downloadTemplate() {
          if (!this.canCost) return;
          try {
            this.downloadSheet(await this.api("costTemplate?"+this.qs({product_id:this.templateProduct})));
          } catch(e) { this.error(e); }
        },
        async readCosts(event) {
          const file=event.target.files[0];
          event.target.value="";
          if (!file || !this.canCost || this.importBusy) return;
          const seq=++this.importSeq;
          this.importName=file.name;
          this.importError=this.importData="";
          this.importResult=null;
          if (!/\.xlsx$/i.test(file.name) || file.size>2097152) {
            this.importError="请选择 2 MB 以内的 .xlsx 文件";
            return;
          }
          this.importBusy=true;
          try {
            const data=await new Promise((resolve,reject)=>{
              const reader=new FileReader();
              reader.onload=()=>resolve(reader.result.split(",")[1]);
              reader.onerror=()=>reject(Error("文件读取失败"));
              reader.readAsDataURL(file);
            });
            const d=await this.api("importCosts",{file:data});
            if(seq===this.importSeq){ this.importData=data; this.importResult=d; }
          } catch(e) {
            if(seq===this.importSeq) this.importError=e.message;
          } finally {
            if(seq===this.importSeq) this.importBusy=false;
          }
        },
        async confirmImport() {
          if(!this.canCost || this.importBusy || !this.importResult || !this.importResult.count) return;
          this.importBusy=true;
          try {
            const d=await this.api("importCosts",{file:this.importData,confirm:1,preview:this.importResult.preview});
            this.importVisible=false;
            this.importData="";
            this.importResult=null;
            this.$message.success("已导入 "+d.added+" 条成本规则");
            this.rulePage=1;
            await this.loadRules();
          } catch(e) { this.importError=e.message; this.importResult=null; }
          finally { this.importBusy=false; }
        },
        async saveRule() {
          if (!this.canCost || this.saving) return;
          const f = this.ruleForm;
          if (!f.product_ids.length || !f.effective || (f.new_cost === "" && f.renew_cost === ""))
            return this.$message.warning("请选择商品、日期并填写至少一种成本");
          if ([f.new_cost, f.renew_cost].some((v) => v !== "" && !this.validAmount(v, true)))
            return this.$message.warning("成本应为非负金额，最多两位小数");
          this.saving = true;
          try {
            await this.api("rule", f);
            this.ruleVisible = false;
            this.rulePage = 1;
            this.$message.success("成本规则已保存");
            await this.loadRules();
          } catch (e) {
            this.error(e);
          } finally {
            this.saving = false;
          }
        },
        resetOrders() {
          Object.assign(this.filter,{ product_id:"", keyword:"", kind:"", state:"", page:1 });
          this.loadOrders();
        },
        searchOrders() {
          this.filter.page = 1;
          this.loadOrders();
        },
        changeOrderPage(e) {
          this.filter.page = e.current;
          this.filter.limit = e.pageSize || this.filter.limit;
          this.loadOrders();
        },
        async loadOrders() {
          if (!this.canReport) return;
          const request=++this.ordersSeq;
          this.orders=[]; this.orderCount=0;
          this.ordersLoading = true;
          try {
            const d = await this.api("orders?" + this.qs(this.orderParams()));
            if(request!==this.ordersSeq)return;
            this.orders = d.list || [];
            this.orderCount = Number(d.count || 0);
            const last = Math.max(1, Math.ceil(this.orderCount / this.filter.limit));
            if (this.filter.page > last) {
              this.filter.page = last;
              return await this.loadOrders();
            }
          } catch (e) {
            if(request===this.ordersSeq)this.error(e);
          } finally {
            if(request===this.ordersSeq)this.ordersLoading = false;
          }
        },
        orderLink(id) {
          return (
            location.pathname.split("/plugin/")[0] + "/order_details.htm" + "?id=" + encodeURIComponent(id)
          );
        },
        openAdjust(row) {
          if (!this.canCost) return;
          this.selectedOrder = row;
          this.adjustForm = { amount: row.base_cost == null ? "" : String(row.base_cost), note: "" };
          this.adjustVisible = true;
        },
        async saveAdjust() {
          if (!this.canCost || this.saving) return;
          const f = this.adjustForm;
          if (!this.validAmount(f.amount, true) || !f.note)
            return this.$message.warning("请填写成本和修正原因");
          this.saving = true;
          try {
            await this.api("adjust", {
              item_id: this.selectedOrder.item_id,
              amount: f.amount,
              note: f.note,
              revision: this.selectedOrder.revision,
            });
            this.adjustVisible = false;
            this.$message.success("成本已修正");
            await this.loadOrders();
            await this.loadOverview();
          } catch (e) {
            this.error(e);
          } finally {
            this.saving = false;
          }
        },
        openRebate(row) {
          if (!this.canCost) return;
          this.selectedOrder = row;
          this.rebateForm = { amount: "", date: this.today, note: "", token: this.token() };
          this.rebateVisible = true;
        },
        async saveRebate() {
          if (!this.canCost || this.saving) return;
          const f = this.rebateForm;
          if (!this.validAmount(f.amount) || !f.date || !f.note)
            return this.$message.warning("请填写金额、日期和备注");
          this.saving = true;
          try {
            await this.api("rebate", { item_id: this.selectedOrder.item_id, ...f, token: f.token });
            this.rebateVisible = false;
            this.$message.success("采购退回已登记");
            await this.loadOrders();
            await this.loadOverview();
          } catch (e) {
            this.error(e);
          } finally {
            this.saving = false;
          }
        },
        async openHistory(row) {
          const request = ++this.historySeq;
          this.history = [];
          this.historyVisible = false;
          try {
            const d = await this.api("history?" + this.qs({ item_id: row.item_id }));
            if (request !== this.historySeq) return;
            this.historyTitle = "成本历史 · 订单 #" + row.order_no + " · 订单项 #" + row.item_id;
            this.history = d.list || [];
            this.historyVisible = true;
          } catch (e) {
            if (request === this.historySeq) this.error(e);
          }
        },
        async previewRebuild() {
          if (!this.canCost) return;
          try {
            const d = await this.api("rebuild", { ...this.periodParams(), confirm: 0 });
            this.rebuildPreview = d;
            this.rebuildVisible = true;
          } catch (e) {
            this.error(e);
          }
        },
        async runRebuild() {
          if (!this.canCost || this.saving) return;
          this.saving = true;
          try {
            const d = await this.api("rebuild", {
              ...this.periodParams(),
              confirm: 1,
              preview: this.rebuildPreview.preview,
            });
            this.rebuildVisible = false;
            this.$message.success("已补算 " + (d.added || 0) + " 项");
            await this.loadRules();
            await this.loadOverview();
            await this.loadOrders();
          } catch (e) {
            this.error(e);
          } finally {
            this.saving = false;
          }
        },
        downloadSheet(d) {
            if (!/^[\w\u4e00-\u9fa5. -]+\.xlsx$/i.test(d.filename || "")) throw Error("导出文件名无效");
            const binary = atob(d.base64 || "");
            const bytes = new Uint8Array(binary.length);
            for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
            const link = document.createElement("a");
            link.href = URL.createObjectURL(
              new Blob([bytes], {
                type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
              }),
            );
            link.download = d.filename;
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        },
        async exportOrders() {
          if (!this.canExport || this.exporting) return;
          this.exporting = true;
          try {
            const d = await this.api("export?" + this.qs(this.orderParams()));
            this.downloadSheet(d);
          } catch (e) {
            this.error(e);
          } finally {
            this.exporting = false;
          }
        },
        token() {
          return window.crypto && crypto.randomUUID
            ? crypto.randomUUID()
            : String(Date.now()) + "-" + Math.random().toString(36).slice(2);
        },
        searchAccounts() {
          this.accountFilter.page = 1;
          this.loadAccounts();
        },
        changeAccountPage(e) {
          this.accountFilter.page = e.current;
          this.accountFilter.limit = e.pageSize;
          this.loadAccounts();
        },
        async loadAccounts() {
          if (!this.canAccounts) return;
          const request=++this.accountsSeq;
          this.accounts=[]; this.accountCount=0;
          this.accountsLoading = true;
          try {
            const d = await this.api(
              "accounts?" + this.qs({ ...this.periodParams(), ...this.accountFilter }),
            );
            if(request!==this.accountsSeq)return;
            this.accounts = d.list || [];
            this.accountCount = Number(d.count || 0);
            const last = Math.max(1, Math.ceil(this.accountCount / this.accountFilter.limit));
            if (this.accountFilter.page > last) {
              this.accountFilter.page = last;
              return await this.loadAccounts();
            }
          } catch (e) {
            if(request===this.accountsSeq)this.error(e);
          } finally {
            if(request===this.accountsSeq)this.accountsLoading = false;
          }
        },
        openPayable() {
          if (!this.canAccounts) return;
          this.payableForm = {
            supplier: "",
            order_id: "",
            date: this.today,
            amount: "",
            note: "",
            token: this.token(),
          };
          this.payableVisible = true;
        },
        async savePayable() {
          if (!this.canAccounts || this.saving) return;
          const f = this.payableForm;
          if (!f.supplier || !f.date || !this.validAmount(f.amount))
            return this.$message.warning("请填写供应商、日期和金额");
          this.saving = true;
          try {
            await this.api("payable", f);
            this.payableVisible = false;
            this.accountFilter.mode = "payable";
            this.accountFilter.keyword = "";
            this.accountFilter.page = 1;
            if (f.date < this.period[0] || f.date > this.period[1]) this.period = [f.date, f.date];
            this.$message.success("应付已登记");
            await this.loadAccounts();
          } catch (e) {
            this.error(e);
          } finally {
            this.saving = false;
          }
        },
        openPayment(row) {
          if (!this.canAccounts) return;
          this.paymentForm = {
            id: row.id,
            date: this.today,
            amount: row.balance,
            note: "",
            token: this.token(),
          };
          this.paymentVisible = true;
        },
        async savePayment() {
          if (!this.canAccounts || this.saving) return;
          const f = this.paymentForm;
          if (!f.date || !this.validAmount(f.amount)) return this.$message.warning("请填写付款日期和金额");
          this.saving = true;
          try {
            await this.api("payment", f);
            this.paymentVisible = false;
            this.$message.success("付款已登记");
            await this.loadAccounts();
          } catch (e) {
            this.error(e);
          } finally {
            this.saving = false;
          }
        },
      },
      mounted() {
        this.init();
      },
    }).$mount(document.getElementById("content"));
    if (typeof previousOnload === "function") previousOnload();
  };
})(window);
