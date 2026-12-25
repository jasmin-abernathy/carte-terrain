package org.lepotager.carteterrain;

import android.Manifest;
import chat.simplex.app.R;
import chat.simplex.app.CarteTerrainChatBridge;
import android.app.Activity;
import android.app.AlertDialog;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.os.Bundle;
import android.webkit.CookieManager;
import android.webkit.GeolocationPermissions;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebStorage;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

public class MainActivity extends Activity {
    private static final String PREFS = "instance";
    private static final int LOCATION = 21, NOTIFY = 22, CHOOSE_FILE = 23, SAVE_FILE = 24;
    private android.webkit.ValueCallback<android.net.Uri[]> fileCallback;
    private String pendingDownload;
    private static final int BG = Color.rgb(244,246,241), INK = Color.rgb(23,46,42);
    private WebView web;
    private String instance;
    private GeolocationPermissions.Callback locationCallback;
    private String locationOrigin;
    private LinearLayout root;

    @Override public void onCreate(Bundle state) {
        super.onCreate(state);
        instance = getSharedPreferences(PREFS, MODE_PRIVATE).getString("url", "");
        try { instance = InstanceAddress.parse(instance); showWeb(); }
        catch (IllegalArgumentException ex) { instance = ""; showSetup(); }
    }
    private int dp(int value) { return Math.round(value * getResources().getDisplayMetrics().density); }
    private LinearLayout base() {
        LinearLayout l = new LinearLayout(this);
        l.setOrientation(LinearLayout.VERTICAL); l.setBackgroundColor(BG);
        // Android 15 edge-to-edge: reserve system bars without covering the map.
        l.setOnApplyWindowInsetsListener((v, w) -> {
            v.setPadding(w.getSystemWindowInsetLeft(), w.getSystemWindowInsetTop(),
                w.getSystemWindowInsetRight(), w.getSystemWindowInsetBottom());
            return w;
        });
        root = l; setContentView(l); l.requestApplyInsets(); return l;
    }
    private TextView text(String value, int size) {
        TextView t = new TextView(this); t.setText(value); t.setTextSize(size); t.setTextColor(INK); return t;
    }
    private Button button(String value, Runnable action) {
        Button b = new Button(this); b.setText(value); b.setAllCaps(false); b.setOnClickListener(v -> action.run()); return b;
    }
    private void stopWeb() {
        if (web != null) {
            web.stopLoading(); web.destroy(); web = null;
        }
    }
    private void showSetup() {
        stopWeb(); LinearLayout outer = base();
        ScrollView scroll = new ScrollView(this); outer.addView(scroll, new LinearLayout.LayoutParams(-1,-1));
        LinearLayout form = new LinearLayout(this); form.setOrientation(LinearLayout.VERTICAL); form.setPadding(dp(24),dp(32),dp(24),dp(24)); scroll.addView(form);
        form.addView(text(getString(R.string.ct_app_name), 28));
        TextView description = text(getString(R.string.ct_setup_description), 16);
        description.setPadding(0,dp(14),0,dp(22)); form.addView(description);
        EditText input = new EditText(this); input.setSingleLine(true); input.setHint(getString(R.string.ct_setup_hint)); input.setTextColor(INK);
        input.setInputType(android.text.InputType.TYPE_CLASS_TEXT | android.text.InputType.TYPE_TEXT_VARIATION_URI);
        input.setText(instance); form.addView(input, new LinearLayout.LayoutParams(-1,-2));
        form.addView(button(getString(R.string.ct_verify_connect), () -> {
            try {
                String address = InstanceAddress.parse(input.getText().toString());
                new AlertDialog.Builder(this).setTitle(getString(R.string.ct_confirm_server))
                    .setMessage(address + "\n\n" + getString(R.string.ct_confirm_message))
                    .setNegativeButton(getString(R.string.ct_cancel), null).setPositiveButton(getString(R.string.ct_connect), (d,w) -> connect(address)).show();
            } catch (IllegalArgumentException ex) { input.setError(getString(addressError(ex))); }
        }));
        if (!instance.isEmpty()) form.addView(button(getString(R.string.ct_back_map), this::showWeb));
        TextView help = text(getString(R.string.ct_setup_help), 14);
        help.setPadding(0,dp(20),0,0); form.addView(help);
    }
    private int addressError(IllegalArgumentException ex) {
        switch (String.valueOf(ex.getMessage())) {
            case "err_required": return R.string.ct_err_required;
            case "err_code_length": return R.string.ct_err_code_length;
            case "err_code_invalid": return R.string.ct_err_code_invalid;
            case "err_address_length": return R.string.ct_err_address_length;
            default: return R.string.ct_err_address_invalid;
        }
    }
    private void connect(String address) {
        if (!instance.equals(address)) {
            NotifyJob.disable(this);
            stopWeb();
            CookieManager.getInstance().removeAllCookies(done -> {
                CookieManager.getInstance().flush(); WebStorage.getInstance().deleteAllData(); openInstance(address);
            });
        } else openInstance(address);
    }
    private void openInstance(String address) {
        instance = address; getSharedPreferences(PREFS,MODE_PRIVATE).edit().putString("url",address).apply(); showWeb();
    }
    private void showWeb() {
        stopWeb(); LinearLayout outer = base();
        web = new WebView(this); outer.addView(web,new LinearLayout.LayoutParams(-1,0,1));
        WebSettings settings = web.getSettings();
        settings.setUserAgentString(settings.getUserAgentString() + " CarteTerrainAndroid/1.3.1");
        settings.setJavaScriptEnabled(true); settings.setDomStorageEnabled(true); settings.setGeolocationEnabled(true);
        settings.setAllowFileAccess(false); settings.setAllowContentAccess(false); settings.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        settings.setJavaScriptCanOpenWindowsAutomatically(false); settings.setSupportMultipleWindows(false);
        settings.setSafeBrowsingEnabled(true);
        CookieManager.getInstance().setAcceptCookie(true); CookieManager.getInstance().setAcceptThirdPartyCookies(web,false);
        web.addJavascriptInterface(new NotificationBridge(), "CTAndroidNotify");
        web.setDownloadListener((url,ua,contentDisposition,mime,length)->{
            if(!InstanceAddress.sameOrigin(instance,url)||!url.startsWith("https://")||length>16*1024*1024)return;
            pendingDownload=url;
            Intent save=new Intent(Intent.ACTION_CREATE_DOCUMENT).setType("application/octet-stream").addCategory(Intent.CATEGORY_OPENABLE);
            String filename=android.webkit.URLUtil.guessFileName(url,contentDisposition,mime);
            save.putExtra(Intent.EXTRA_TITLE,filename.replace('/', '_').replace('\\', '_').replace('\r', '_').replace('\n', '_'));
            try{startActivityForResult(save,SAVE_FILE);}catch(Exception ex){pendingDownload=null;}
        });
        web.setWebViewClient(new WebViewClient() {
            // Compatibility with instances installed before the native-app header fix.
            @Override public void onPageFinished(WebView view, String url) {
                super.onPageFinished(view, url);
                if (view == web && InstanceAddress.sameOrigin(instance, url)) {
                    view.evaluateJavascript("document.querySelectorAll(\'[data-android-connect]\').forEach(function(b){b.style.setProperty(\'display\',\'none\',\'important\');});", null);
                }
            }
            @Override public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                if (!request.isForMainFrame()) return false;
                String url=request.getUrl().toString();
                if (InstanceAddress.sameOrigin(instance,url)) {
                    String query=request.getUrl().getEncodedQuery();
                    if ((url.equals(instance+"?ct_native_chat=1") || url.equals(instance+"?ct_native_chat=create"))
                        && request.hasGesture() && view==web && InstanceAddress.sameOrigin(instance,view.getUrl())) {
                        CarteTerrainChatBridge.open(MainActivity.this,instance,"ct_native_chat=create".equals(query));
                        return true;
                    }
                    return false;
                }
                if (request.hasGesture() && "https".equalsIgnoreCase(request.getUrl().getScheme())) {
                    try { startActivity(new Intent(Intent.ACTION_VIEW,request.getUrl())); }
                    catch (Exception ex) { Toast.makeText(MainActivity.this,getString(R.string.ct_link_unavailable),Toast.LENGTH_SHORT).show(); }
                }
                return true;
            }
        });
        web.setWebChromeClient(new WebChromeClient() {
            @Override public boolean onShowFileChooser(WebView view,android.webkit.ValueCallback<android.net.Uri[]> callback,FileChooserParams params){
                if(view!=web||!InstanceAddress.sameOrigin(instance,view.getUrl())){callback.onReceiveValue(null);return true;}
                if(fileCallback!=null)fileCallback.onReceiveValue(null);
                fileCallback=callback;
                try{startActivityForResult(params.createIntent(),CHOOSE_FILE);}catch(Exception ex){fileCallback=null;callback.onReceiveValue(null);}
                return true;
            }
            @Override public void onGeolocationPermissionsShowPrompt(String origin, GeolocationPermissions.Callback callback) {
                if (!InstanceAddress.sameOrigin(instance,origin)) {callback.invoke(origin,false,false);return;}
                if (checkSelfPermission(Manifest.permission.ACCESS_FINE_LOCATION)==PackageManager.PERMISSION_GRANTED ||
                    checkSelfPermission(Manifest.permission.ACCESS_COARSE_LOCATION)==PackageManager.PERMISSION_GRANTED) {
                    callback.invoke(origin,true,false); return;
                }
                if (locationCallback!=null) locationCallback.invoke(locationOrigin,false,false);
                locationCallback=callback; locationOrigin=origin;
                requestPermissions(new String[]{Manifest.permission.ACCESS_FINE_LOCATION,Manifest.permission.ACCESS_COARSE_LOCATION},LOCATION);
            }
        });
        web.loadUrl(instance);
    }
    private final class NotificationBridge {
        @android.webkit.JavascriptInterface public boolean active(){return NotifyJob.active(MainActivity.this);}
        @android.webkit.JavascriptInterface public void enable(String token){
            if(token==null||!token.matches("[a-f0-9]{64}"))return;
            runOnUiThread(()->{
                if(web==null||!InstanceAddress.sameOrigin(instance,web.getUrl()))return;
                boolean fr=java.util.Locale.getDefault().getLanguage().equals("fr");
                new AlertDialog.Builder(MainActivity.this).setTitle(fr?"Notifications Android":"Android notifications")
                  .setMessage(fr?"Autoriser une vérification périodique des nouveaux messages en arrière-plan ?":"Allow periodic background checks for new messages?")
                  .setNegativeButton(android.R.string.cancel,null).setPositiveButton(android.R.string.ok,(d,w)->{
                    if(android.os.Build.VERSION.SDK_INT>=33&&checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS)!=PackageManager.PERMISSION_GRANTED)
                      requestPermissions(new String[]{Manifest.permission.POST_NOTIFICATIONS},NOTIFY);
                    NotifyJob.enable(MainActivity.this,instance,token);
                    if(web!=null)web.evaluateJavascript("window.dispatchEvent(new Event('ct-native-notifications'))",null);
                  }).show();
            });
        }
        @android.webkit.JavascriptInterface public void disable(){runOnUiThread(()->NotifyJob.disable(MainActivity.this));}
    }
    @Override protected void onActivityResult(int request,int result,Intent data){
        super.onActivityResult(request,result,data);
        if(request==CHOOSE_FILE&&fileCallback!=null){fileCallback.onReceiveValue(WebChromeClient.FileChooserParams.parseResult(result,data));fileCallback=null;}
        if(request==SAVE_FILE){String url=pendingDownload;pendingDownload=null;if(result!=RESULT_OK||data==null||data.getData()==null||url==null||!InstanceAddress.sameOrigin(instance,url))return;
            android.net.Uri dest=data.getData();String cookie=CookieManager.getInstance().getCookie(url);
            new Thread(()->{try{
                java.net.HttpURLConnection c=(java.net.HttpURLConnection)new java.net.URL(url).openConnection();c.setInstanceFollowRedirects(false);c.setConnectTimeout(10000);c.setReadTimeout(20000);
                if(cookie!=null)c.setRequestProperty("Cookie",cookie);
                try{if(c.getResponseCode()!=200)throw new java.io.IOException();try(var in=c.getInputStream();var out=getContentResolver().openOutputStream(dest,"w")){
                    if(out==null)throw new java.io.IOException();byte[] b=new byte[8192];int n,total=0;while((n=in.read(b))!=-1){total+=n;if(total>16*1024*1024)throw new java.io.IOException();out.write(b,0,n);}
                }}finally{c.disconnect();}
            }catch(Exception ex){runOnUiThread(()->Toast.makeText(MainActivity.this,getString(R.string.ct_link_unavailable),Toast.LENGTH_SHORT).show());}},"ct-download").start();
        }
    }
    @Override public void onRequestPermissionsResult(int code,String[] permissions,int[] results) {
        super.onRequestPermissionsResult(code,permissions,results);
        if(code==NOTIFY&&(results.length==0||results[0]!=PackageManager.PERMISSION_GRANTED))NotifyJob.disable(this);
        if(code==LOCATION && locationCallback!=null){
            boolean allowed=InstanceAddress.sameOrigin(instance,locationOrigin) &&
                (checkSelfPermission(Manifest.permission.ACCESS_FINE_LOCATION)==PackageManager.PERMISSION_GRANTED ||
                checkSelfPermission(Manifest.permission.ACCESS_COARSE_LOCATION)==PackageManager.PERMISSION_GRANTED);
            locationCallback.invoke(locationOrigin,allowed,false);locationCallback=null;locationOrigin=null;
        }
    }
    @Override public void onBackPressed(){if(web!=null&&web.canGoBack())web.goBack();else if(web!=null)showSetup();else super.onBackPressed();}
    @Override protected void onPause(){super.onPause();CookieManager.getInstance().flush();}
    @Override protected void onDestroy(){if(locationCallback!=null){locationCallback.invoke(locationOrigin,false,false);locationCallback=null;}if(fileCallback!=null){fileCallback.onReceiveValue(null);fileCallback=null;}stopWeb();super.onDestroy();}
}

