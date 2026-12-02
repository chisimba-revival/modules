/** Google handles checkout; only the backend can change app access. */
export class PlayPurchases {
  constructor({access,native,request,changed,product}){Object.assign(this,{access,native,request,changed});this.mapping=product;this.config=null;this.product=null;this.busy=false;}
  async preview(){
    const product=await this.native.product({productId:this.mapping.productId,basePlan:this.mapping.basePlan});
    if(product.productId!==this.mapping.productId||product.period!=="P1Y"||typeof product.price!=="string"||!product.price||product.price.length>100)throw Error("Google Play did not return an annual price.");
    return product;
  }
  async load(){
    this.product=null;this.config=null;
    if(!this.access.record)await this.access.ensureDevice();
    const key=this.access.record.key;const config=await this.request('billingconfig',{},key);
    if(this.access.record?.key!==key)throw Error('Your account changed. Check subscription options again.');
    if(typeof config.enabled!=='boolean'||config.package!==this.mapping.package||!/^\w[\w.-]{0,99}$/.test(config.product_id)||!/^\w[\w-]{0,62}$/.test(config.base_plan))throw Error('Subscription setup is unavailable.');
    this.config={...config,key};if(!config.enabled||this.access.record.status.lifetime)return;
    if(!/^(?:[a-f0-9]{64}|g[a-f0-9]{63})$/.test(config.account_id))throw Error('Could not prepare checkout. Please try again.');
    const product=await this.native.product({productId:config.product_id,basePlan:config.base_plan});
    if(product.productId!==config.product_id||product.period!=='P1Y'||typeof product.price!=='string'||!product.price||product.price.length>100)throw Error('Google Play did not return an annual price.');
    if(this.access.record?.key!==key)throw Error('Your account changed. Check subscription options again.');
    this.product=product;
  }
  async exclusive(work){if(this.busy)throw Error('Please wait for the current purchase check.');this.busy=true;try{return await work();}finally{this.busy=false;}}
  async buy(){return this.exclusive(async()=>{
    if(!this.access.record||this.config?.key!==this.access.record.key||!this.config?.enabled||!this.product)throw Error('Reload the Google Play price and try again.');
    if(this.access.active)throw Error('You already have premium access.');
    const key=this.access.record.key;
    const owned=await this.native.restore();
    if(Array.isArray(owned.purchases)&&owned.purchases.some(p=>Array.isArray(p.products)&&p.products.includes(this.config.product_id)))return this.process(owned,key);
    if(this.access.record?.key!==key)throw Error('Access changed. Please try again.');
    const result=await this.native.purchase({accountId:this.config.account_id});
    if(result.cancelled)return 'Purchase cancelled. No access changes were made.';
    return this.process(result,key);
  });}
  async restore(){return this.exclusive(async()=>{
    if(!this.access.record||!this.config?.enabled)throw Error('Prepare Google Play restoration and try again.');
    const key=this.access.record.key;return this.process(await this.native.restore(),key);
  });}
  async process(result,key){
    if(!Array.isArray(result.purchases))throw Error('Google Play returned an unexpected response.');
    let verified=0,pending=false,failed=false;
    for(const purchase of result.purchases){
      if(!Array.isArray(purchase.products)||!purchase.products.includes(this.config.product_id))continue;
      if(purchase.state==='pending'){pending=true;continue;}
      if(purchase.state!=='purchased'||typeof purchase.token!=='string'||purchase.token.length>4096){failed=true;continue;}
      if(this.access.record?.key!==key)throw Error('Your account changed. Restore purchases after signing in.');
      try{await this.request('verifypurchase',{purchase_token:purchase.token},key);verified++;}catch{failed=true;}
    }
    if(this.access.record?.key!==key)throw Error('Your account changed. Restore purchases after signing in.');
    // Never unlock from PurchaseState, local receipts, or an empty restore result.
    await this.access.refresh();await this.changed();
    if(failed)throw Error('A purchase could not be verified. Your Google Play purchase is retained. Try Restore purchases again when connected, using the original connected account if this purchase was account-linked.');
    if(pending)return 'Payment is pending in Google Play. Premium starts after payment is confirmed.';
    if(verified&&this.access.active)return 'Purchase verified. Premium is ready.';
    return this.access.active?'Your premium access is up to date.':'No active subscription was found for this Google Play account.';
  }
}

