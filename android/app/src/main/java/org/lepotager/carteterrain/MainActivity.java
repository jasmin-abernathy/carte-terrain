package org.lepotager.carteterrain;

import android.Manifest;
import android.app.Activity;
import android.app.AlertDialog;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.net.Uri;
import android.os.Bundle;
import android.view.Gravity;
import android.view.View;
import android.view.WindowInsets;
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

public final class MainActivity extends Activity {
    private static final String PREFS = "instance";
    private static final int LOCATION = 21;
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
        form.addView(text("Carte Terrain", 28));
        TextView description = text("Connecte ton instance privée avec son code de synchronisation ou son adresse HTTPS.", 16);
        description.setPadding(0,dp(14),0,dp(22)); form.addView(description);
        EditText input = new EditText(this); input.setSingleLine(true); input.setHint("Code CT1… ou https://…"); input.setTextColor(INK);
        input.setInputType(android.text.InputType.TYPE_CLASS_TEXT | android.text.InputType.TYPE_TEXT_VARIATION_URI);
        input.setText(instance); form.addView(input, new LinearLayout.LayoutParams(-1,-2));
        form.addView(button("Vérifier et connecter", () -> {
            try {
                String address = InstanceAddress.parse(input.getText().toString());
                new AlertDialog.Builder(this).setTitle("Confirmer le serveur")
                    .setMessage(address + "\n\nVérifie cette adresse. Tu te connecteras ensuite avec ton compte habituel.")
                    .setNegativeButton("Annuler", null).setPositiveButton("Connecter", (d,w) -> connect(address)).show();
            } catch (IllegalArgumentException ex) { input.setError(ex.getMessage()); }
        }));
        if (!instance.isEmpty()) form.addView(button("Revenir à la carte", this::showWeb));
        TextView help = text("Le code se trouve dans « Application Android » sur le site. Il ne contient aucun identifiant ni mot de passe.", 14);
        help.setPadding(0,dp(20),0,0); form.addView(help);
    }
    private void connect(String address) {
        if (!instance.equals(address)) {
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
        LinearLayout bar = new LinearLayout(this); bar.setOrientation(LinearLayout.HORIZONTAL); bar.setGravity(Gravity.CENTER_VERTICAL);
        TextView host = text(Uri.parse(instance).getHost(), 14); host.setSingleLine(true); host.setEllipsize(android.text.TextUtils.TruncateAt.END);
        host.setPadding(dp(12),0,0,0); bar.addView(host,new LinearLayout.LayoutParams(0,-2,1));
        bar.addView(button("Accueil", () -> {if (web!=null) web.loadUrl(instance);}));
        bar.addView(button("Instance", this::showSetup)); outer.addView(bar,new LinearLayout.LayoutParams(-1,-2));
        web = new WebView(this); outer.addView(web,new LinearLayout.LayoutParams(-1,0,1));
        WebSettings settings = web.getSettings();
        settings.setJavaScriptEnabled(true); settings.setDomStorageEnabled(true); settings.setGeolocationEnabled(true);
        settings.setAllowFileAccess(false); settings.setAllowContentAccess(false); settings.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        settings.setJavaScriptCanOpenWindowsAutomatically(false); settings.setSupportMultipleWindows(false);
        settings.setSafeBrowsingEnabled(true);
        CookieManager.getInstance().setAcceptCookie(true); CookieManager.getInstance().setAcceptThirdPartyCookies(web,false);
        web.setWebViewClient(new WebViewClient() {
            @Override public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                if (!request.isForMainFrame()) return false;
                String url=request.getUrl().toString();
                if (InstanceAddress.sameOrigin(instance,url)) return false;
                if (request.hasGesture() && "https".equalsIgnoreCase(request.getUrl().getScheme())) {
                    try { startActivity(new Intent(Intent.ACTION_VIEW,request.getUrl())); }
                    catch (Exception ex) { Toast.makeText(MainActivity.this,"Lien externe indisponible.",Toast.LENGTH_SHORT).show(); }
                }
                return true;
            }
        });
        web.setWebChromeClient(new WebChromeClient() {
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
    @Override public void onRequestPermissionsResult(int code,String[] permissions,int[] results) {
        super.onRequestPermissionsResult(code,permissions,results);
        if(code==LOCATION && locationCallback!=null){
            boolean allowed=InstanceAddress.sameOrigin(instance,locationOrigin) &&
                (checkSelfPermission(Manifest.permission.ACCESS_FINE_LOCATION)==PackageManager.PERMISSION_GRANTED ||
                checkSelfPermission(Manifest.permission.ACCESS_COARSE_LOCATION)==PackageManager.PERMISSION_GRANTED);
            locationCallback.invoke(locationOrigin,allowed,false);locationCallback=null;locationOrigin=null;
        }
    }
    @Override public void onBackPressed(){if(web!=null&&web.canGoBack())web.goBack();else if(web!=null)showSetup();else super.onBackPressed();}
    @Override protected void onPause(){super.onPause();CookieManager.getInstance().flush();}
    @Override protected void onDestroy(){if(locationCallback!=null){locationCallback.invoke(locationOrigin,false,false);locationCallback=null;}stopWeb();super.onDestroy();}
}
