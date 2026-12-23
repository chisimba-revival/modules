package org.chisimba.wild;

import android.app.Activity;
import android.content.SharedPreferences;
import com.android.billingclient.api.*;
import java.time.LocalDate;
import java.util.Collections;
import java.util.List;
import java.util.function.Consumer;

/** One durable, non-consumable unlock. No Chisimba identity or payment endpoint. */
final class PlayUnlock {
    private static final String SKU="wild_lifetime";
    private static final String TYPE=BillingClient.ProductType.INAPP;
    private final Activity activity;
    private final SharedPreferences prefs;
    private final Consumer<String> notify;
    private final BillingClient client;
    private final LocalDate start;
    private volatile ProductDetails product;
    private boolean connecting;

    PlayUnlock(Activity activity, Consumer<String> notify) {
        this.activity=activity;
        this.notify=notify;
        prefs=activity.getSharedPreferences("access",Activity.MODE_PRIVATE);
        start=LocalDate.parse(prefs.getString("start",LocalDate.now().toString()));
        prefs.edit().putString("start",start.toString()).apply();
        client=BillingClient.newBuilder(activity)
            .enablePendingPurchases(PendingPurchasesParams.newBuilder().enableOneTimeProducts().build())
            .enableAutoServiceReconnection()
            .setListener((result,items)->{
                if (ok(result) && items!=null) process(items,false);
                else if (result.getResponseCode()==BillingClient.BillingResponseCode.ITEM_ALREADY_OWNED) refresh();
                else notify.accept(result.getResponseCode()==BillingClient.BillingResponseCode.USER_CANCELED?
                        "Purchase cancelled.":"Check Google Play and restore purchases before retrying.");
            }).build();
    }
    private static boolean ok(BillingResult result) { return result.getResponseCode()==BillingClient.BillingResponseCode.OK; }
    boolean owned(){return prefs.getBoolean("owned",false);}
    boolean writable(){return Access.writable(start,LocalDate.now(),owned());}
    String expiry(){return start.plusMonths(1).toString();}
    String price(){
        ProductDetails p=product;
        return p==null?"":p.getOneTimePurchaseOfferDetails().getFormattedPrice();
    }
    void refresh(){
        if (client.isReady()){query();return;}
        if (connecting)return;
        connecting=true;
        client.startConnection(new BillingClientStateListener(){
            public void onBillingServiceDisconnected(){connecting=false;}
            public void onBillingSetupFinished(BillingResult result){
                connecting=false;
                if(ok(result))query();
                else notify.accept("Play unavailable. Saved access remains available offline.");
            }
        });
    }
    private void query(){
        client.queryPurchasesAsync(QueryPurchasesParams.newBuilder().setProductType(TYPE).build(),(result,items)->{
            if(ok(result))process(items,true);
            else notify.accept("Could not restore purchases. Check Google Play.");
        });
        QueryProductDetailsParams.Product item=QueryProductDetailsParams.Product.newBuilder()
            .setProductId(SKU).setProductType(TYPE).build();
        client.queryProductDetailsAsync(QueryProductDetailsParams.newBuilder().setProductList(Collections.singletonList(item)).build(),
            (result,details)->{
                product=null;
                if(ok(result))for(ProductDetails p:details.getProductDetailsList()){
                    if(SKU.equals(p.getProductId()) && p.getOneTimePurchaseOfferDetails()!=null)product=p;
                }
                notify.accept("");
            });
    }
    private void process(List<Purchase> items,boolean complete){
        boolean active=false,pending=false;
        for(Purchase p:items){
            if(!p.getProducts().contains(SKU) || !activity.getPackageName().equals(p.getPackageName()))continue;
            if(p.getPurchaseState()==Purchase.PurchaseState.PENDING)pending=true;
            if(p.getPurchaseState()!=Purchase.PurchaseState.PURCHASED)continue;
            active=true;
            prefs.edit().putBoolean("owned",true).apply();
            if(!p.isAcknowledged())client.acknowledgePurchase(AcknowledgePurchaseParams.newBuilder()
                .setPurchaseToken(p.getPurchaseToken()).build(), result->{
                    if(!ok(result))notify.accept("Purchase acknowledgement pending. Reopen online to retry.");
                });
        }
        if(complete && !active)prefs.edit().putBoolean("owned",false).apply();
        notify.accept(pending?"Payment pending. Google Play will confirm your purchase.":"");
    }
    void buy(){
        if(owned() || !client.isReady() || product==null){refresh();return;}
        BillingFlowParams.ProductDetailsParams.Builder builder=BillingFlowParams.ProductDetailsParams.newBuilder().setProductDetails(product);
        String token=product.getOneTimePurchaseOfferDetails().getOfferToken();
        if(token!=null && !token.isEmpty())builder.setOfferToken(token);
        BillingResult result=client.launchBillingFlow(activity,BillingFlowParams.newBuilder()
            .setProductDetailsParamsList(Collections.singletonList(builder.build())).build());
        if(!ok(result))notify.accept("Checkout unavailable. Restore purchases or try again later.");
    }
    void close(){client.endConnection();}
}
