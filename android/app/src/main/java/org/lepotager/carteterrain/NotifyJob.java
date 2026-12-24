package org.lepotager.carteterrain;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.app.job.JobInfo;
import android.app.job.JobParameters;
import android.app.job.JobScheduler;
import android.app.job.JobService;
import android.content.ComponentName;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.os.Build;
import org.json.JSONObject;
import java.net.HttpURLConnection;
import java.net.URL;
import java.io.ByteArrayOutputStream;

public final class NotifyJob extends JobService {
    private static final int JOB=6031;
    private static final String CHANNEL="messages";
    private static final String PREF="native_notifications";
    private volatile boolean stopped;
    private static SharedPreferences prefs(Context c){return c.getSharedPreferences(PREF,Context.MODE_PRIVATE);}
    private static boolean french(){return java.util.Locale.getDefault().getLanguage().equals("fr");}
    static boolean active(Context c){return !prefs(c).getString("token","").isEmpty();}
    static void enable(Context c,String instance,String token) {
        prefs(c).edit().putString("url",instance).putString("token",token).putLong("last",-1).apply();
        JobScheduler js=c.getSystemService(JobScheduler.class);
        js.schedule(new JobInfo.Builder(JOB,new ComponentName(c,NotifyJob.class))
          .setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY).setPeriodic(15*60*1000L).setPersisted(true).build());
    }
    static void disable(Context c){prefs(c).edit().clear().apply();c.getSystemService(JobScheduler.class).cancel(JOB);c.getSystemService(NotificationManager.class).cancel(JOB);}
    @Override public boolean onStartJob(JobParameters p){stopped=false;new Thread(()->{
        try{poll();}catch(Exception ignored){}finally{if(!stopped)jobFinished(p,false);}
    },"ct-notifications").start();return true;}
    @Override public boolean onStopJob(JobParameters p){stopped=true;return true;}
    private void poll() throws Exception {
        SharedPreferences sp=prefs(this);String instance=sp.getString("url",""), token=sp.getString("token","");
        if(token.isEmpty()||!token.matches("[a-f0-9]{64}"))return;
        String checked=InstanceAddress.parse(instance);
        URL url=new URL(checked+(checked.contains("?")?"&":"?")+"ct_native_poll=1");
        if(!InstanceAddress.sameOrigin(checked,url.toString()))return;
        HttpURLConnection conn=(HttpURLConnection)url.openConnection();conn.setConnectTimeout(10000);conn.setReadTimeout(10000);conn.setInstanceFollowRedirects(false);
        conn.setRequestProperty("Authorization","Bearer "+token);conn.setRequestProperty("Accept","application/json");
        try {
            int code=conn.getResponseCode();
            if(code==401||code==403){if(token.equals(sp.getString("token","")))disable(this);return;}
            if(code!=200)return;
            ByteArrayOutputStream out=new ByteArrayOutputStream();
            try(var in=conn.getInputStream()){byte[] b=new byte[512];int n;while((n=in.read(b))!=-1){if(out.size()+n>4096)return;out.write(b,0,n);}}
            JSONObject data=new JSONObject(out.toString("UTF-8"));long latest=data.optLong("latest",-1);int unread=data.optInt("unread",-1);
            if(latest<0||unread<0||stopped||!token.equals(sp.getString("token","")))return;
            long previous=sp.getLong("last",-1);sp.edit().putLong("last",Math.max(previous,latest)).apply();
            if(unread>0&&previous>=0&&latest>previous)notifyUser();
        }finally{conn.disconnect();}
    }
    private void notifyUser(){
        if(Build.VERSION.SDK_INT>=33&&checkSelfPermission(android.Manifest.permission.POST_NOTIFICATIONS)!=PackageManager.PERMISSION_GRANTED)return;
        NotificationManager nm=getSystemService(NotificationManager.class);
        nm.createNotificationChannel(new NotificationChannel(CHANNEL,french()?"Messages":"Messages",NotificationManager.IMPORTANCE_DEFAULT));
        Intent i=new Intent(this,MainActivity.class);i.setFlags(Intent.FLAG_ACTIVITY_NEW_TASK|Intent.FLAG_ACTIVITY_CLEAR_TOP);
        PendingIntent pi=PendingIntent.getActivity(this,0,i,PendingIntent.FLAG_IMMUTABLE|PendingIntent.FLAG_UPDATE_CURRENT);
        Notification n=new Notification.Builder(this,CHANNEL).setSmallIcon(android.R.drawable.ic_dialog_email)
          .setContentTitle(french()?"Nouveau message":"New message").setContentText(french()?"Ouvre Carte Terrain pour le lire.":"Open Carte Terrain to read it.")
          .setVisibility(Notification.VISIBILITY_PRIVATE).setContentIntent(pi).setAutoCancel(true).build();
        nm.notify(JOB,n);
    }
}
