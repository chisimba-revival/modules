package org.chisimba.wild;

import android.app.Activity;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.print.PrintAttributes;
import android.print.PrintManager;
import android.provider.CalendarContract;
import android.webkit.*;
import android.widget.Toast;
import android.widget.FrameLayout;
import androidx.core.content.FileProvider;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.webkit.WebViewAssetLoader;
import java.io.*;
import java.nio.charset.StandardCharsets;
import java.time.*;
import java.time.temporal.TemporalAdjusters;

public final class JournalActivity extends Activity {
    private WebView journal;
    private PlayUnlock access;

    @Override protected void onCreate(Bundle state){
        super.onCreate(state);
        journal=new WebView(this);
        access=new PlayUnlock(this, message->runOnUiThread(()->{
            if(isDestroyed())return;
            if(!message.isEmpty())toast(message);
            journal.evaluateJavascript("window.refreshAccess?.()",null);
        }));
        WebViewAssetLoader loader=new WebViewAssetLoader.Builder()
            .addPathHandler("/assets/",new WebViewAssetLoader.AssetsPathHandler(this)).build();
        journal.setWebViewClient(new WebViewClient(){
            @Override public boolean shouldOverrideUrlLoading(WebView view,WebResourceRequest request){return true;}
            @Override public WebResourceResponse shouldInterceptRequest(WebView view,WebResourceRequest request){
                WebResourceResponse result=loader.shouldInterceptRequest(request.getUrl());
                if(result!=null)return result;
                return new WebResourceResponse("text/plain","UTF-8",403,"Blocked",null,null);
            }
        });
        journal.setWebChromeClient(new WebChromeClient());
        WebSettings settings=journal.getSettings();
        settings.setAllowFileAccess(false);
        settings.setAllowContentAccess(false);
        settings.setDomStorageEnabled(true);
        settings.setJavaScriptEnabled(true);
        journal.addJavascriptInterface(new Phone(),"WildPhone");
        // Fixed web controls need a smaller viewport, not padding inside WebView.
        FrameLayout safeArea=new FrameLayout(this);
        safeArea.addView(journal);
        safeArea.setBackgroundColor(0xfff7f4e9);
        androidx.core.view.WindowCompat.setDecorFitsSystemWindows(getWindow(),false);
        var controller=androidx.core.view.WindowCompat.getInsetsController(getWindow(),safeArea);
        controller.setAppearanceLightStatusBars(true);
        controller.setAppearanceLightNavigationBars(true);
        ViewCompat.setOnApplyWindowInsetsListener(safeArea,(v,insets)->{
            var bars=insets.getInsets(WindowInsetsCompat.Type.systemBars()|WindowInsetsCompat.Type.displayCutout()|WindowInsetsCompat.Type.ime());
            v.setPadding(bars.left,bars.top,bars.right,bars.bottom);
            return WindowInsetsCompat.CONSUMED;
        });
        setContentView(safeArea);
        journal.loadUrl("https://appassets.androidplatform.net/assets/index.html");
    }
    @Override protected void onResume(){
        super.onResume();
        journal.evaluateJavascript("window.refreshAccess?.()",null);
        access.refresh();
    }
    @Override protected void onDestroy(){
        access.close();
        journal.destroy();
        super.onDestroy();
    }
    private void toast(String s){Toast.makeText(this,s,Toast.LENGTH_LONG).show();}
    private void launch(Intent intent){
        runOnUiThread(()->{
            try{startActivity(intent);}
            catch(ActivityNotFoundException e){toast("No compatible app is installed.");}
        });
    }
    public final class Phone {
        @JavascriptInterface public boolean writable(){return access.writable();}
        @JavascriptInterface public boolean owned(){return access.owned();}
        @JavascriptInterface public String expiry(){return access.expiry();}
        @JavascriptInterface public String price(){return access.price();}
        @JavascriptInterface public void buy(){runOnUiThread(access::buy);}
        @JavascriptInterface public void restore(){runOnUiThread(access::refresh);}
        @JavascriptInterface public void printJournal(){
            runOnUiThread(()->{
                PrintManager printer=getSystemService(PrintManager.class);
                printer.print("Viewing Potentially Dangerous Animals",journal.createPrintDocumentAdapter("Chisimba Wild"),
                    new PrintAttributes.Builder().setMediaSize(PrintAttributes.MediaSize.ISO_A4).build());
            });
        }
        @JavascriptInterface public void reminder(int day){
            LocalDate next=LocalDate.now().with(TemporalAdjusters.nextOrSame(DayOfWeek.of(day)));
            ZonedDateTime date=next.atTime(17,0).atZone(ZoneId.systemDefault());
            if(date.isBefore(ZonedDateTime.now()))date=date.plusWeeks(1);
            launch(new Intent(Intent.ACTION_INSERT).setData(CalendarContract.Events.CONTENT_URI)
                .putExtra(CalendarContract.Events.TITLE,"Send Chisimba Wild journal")
                .putExtra(CalendarContract.Events.RRULE,"FREQ=WEEKLY")
                .putExtra(CalendarContract.EXTRA_EVENT_BEGIN_TIME,date.toInstant().toEpochMilli())
                .putExtra(CalendarContract.EXTRA_EVENT_END_TIME,date.plusMinutes(10).toInstant().toEpochMilli()));
        }
        @JavascriptInterface public void email(String address,String report){
            if(!android.util.Patterns.EMAIL_ADDRESS.matcher(address).matches())return;
            File dir=new File(getCacheDir(),"exports");
            try{
                if(!dir.isDirectory() && !dir.mkdirs())throw new IOException();
                File file=File.createTempFile("Viewing-Potentially-Dangerous-Animals-",".txt",dir);
                try(FileOutputStream out=new FileOutputStream(file)){
                    out.write(report.getBytes(StandardCharsets.UTF_8));
                }
                File[] files=dir.listFiles();
                if(files!=null)for(File old:files)if(old.lastModified()<System.currentTimeMillis()-86400000L)old.delete();
                Uri uri=FileProvider.getUriForFile(JournalActivity.this,getPackageName()+".exports",file);
                Intent send=new Intent(Intent.ACTION_SEND).setType("text/plain")
                    .putExtra(Intent.EXTRA_EMAIL,new String[]{address})
                    .putExtra(Intent.EXTRA_SUBJECT,"Chisimba Wild · Viewing Potentially Dangerous Animals")
                    .putExtra(Intent.EXTRA_TEXT,"My field journal is attached.")
                    .putExtra(Intent.EXTRA_STREAM,uri).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                launch(Intent.createChooser(send,"Send field journal"));
            }catch(IOException e){runOnUiThread(()->toast("Unable to prepare the journal. Check device storage."));}
        }
    }
}
