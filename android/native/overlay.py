#!/usr/bin/env python3
"""Overlay the Carte Terrain launcher and authorized group registry onto a pinned native engine."""
import pathlib, re, shutil, sys
root=pathlib.Path(sys.argv[1]).resolve()
source=pathlib.Path(__file__).resolve().parents[2]
native=source/'android/native'
android=root/'apps/multiplatform/android'
pkg=android/'src/main/java/chat/simplex/app'
for name in ('MainActivity.kt','VergerActivity.kt','VergerMessagingApi.kt'):
    shutil.copyfile(native/name,pkg/name)
dest=android/'src/main/java/org/lepotager/carteterrain'
dest.mkdir(parents=True,exist_ok=True)
original=source/'android/app/src/main/java/org/lepotager/carteterrain'
for name in ('InstanceAddress.java','NotifyJob.java'):
    shutil.copyfile(original/name,dest/name)
shutil.copyfile(native/'MainActivity.java',dest/'MainActivity.java')
for lang in ('values','values-en'):
    path=source/'android/app/src/main/res'/lang/'strings.xml'
    content=re.sub(r'name="([a-z_]+)"',r'name="ct_\1"',path.read_text())
    target=android/'src/main/res'/lang/'ct_strings.xml'
    target.parent.mkdir(parents=True,exist_ok=True)
    target.write_text(content)
shutil.copyfile(source/'android/app/src/main/res/drawable/ic_map.xml',android/'src/main/res/drawable/ct_ic_map.xml')
gradle=android/'build.gradle.kts'
data=gradle.read_text()
assert 'applicationId = "chat.simplex.app"' in data
data=data.replace('applicationId = "chat.simplex.app"','applicationId = "org.lepotager.carteterrain"')
data=data.replace('"chat.simplex.app${rootProject.extra["application_id.suffix"]}.provider"','"org.lepotager.carteterrain.provider"').replace('"chat.simplex.app.provider"','"org.lepotager.carteterrain.provider"')
data=data.replace('    kotlinOptions {','    compileOptions {\n        sourceCompatibility = JavaVersion.VERSION_17\n        targetCompatibility = JavaVersion.VERSION_17\n    }\n    kotlinOptions {\n        jvmTarget = "17"')
gradle.write_text(data)
manifest=android/'src/main/AndroidManifest.xml'
data=manifest.read_text()
data=data.replace('android:icon="@drawable/ic_verger_launcher"','android:icon="@drawable/ct_ic_map"').replace('android:name=".VergerActivity"','android:name="org.lepotager.carteterrain.MainActivity"')
data=data.replace('  <uses-permission android:name="android.permission.INTERNET" />','  <uses-permission android:name="android.permission.INTERNET" />\n  <uses-permission android:name="android.permission.ACCESS_COARSE_LOCATION" />\n  <uses-permission android:name="android.permission.ACCESS_FINE_LOCATION" />')
data=data.replace('android:name=".MainActivity"\n        android:launchMode="singleTask"\n        android:colorMode="wideColorGamut"\n        android:exported="true"','android:name=".MainActivity"\n        android:launchMode="singleTask"\n        android:colorMode="wideColorGamut"\n        android:exported="false"')
data=data.replace('    <!-- Main activity -->','    <activity android:name=".VergerActivity" android:exported="false" />\n    <service android:name="org.lepotager.carteterrain.NotifyJob" android:permission="android.permission.BIND_JOB_SERVICE" android:exported="true" />\n    <!-- Main activity -->')
data=data.replace('android:name="SimplexApp"','android:name="chat.simplex.app.SimplexApp" android:usesCleartextTraffic="false"')
manifest.write_text(data)
# User-visible brand strings only. Keep upstream identifiers, source notices and licenses.
for p in (root/'apps/multiplatform/common/src/commonMain').rglob('*.xml'):
    content=p.read_text()
    changed=content.replace('Verger Associations','Carte Terrain').replace('SimpleX Chat','Carte Terrain')
    if changed!=content: p.write_text(changed)
