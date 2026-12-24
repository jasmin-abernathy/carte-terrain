package org.lepotager.carteterrain;
import java.util.Base64;
import java.nio.charset.StandardCharsets;
public final class InstanceAddressTest {
    private static void eq(String actual,String expected){if(!actual.equals(expected))throw new AssertionError(actual);}
    private static void reject(String value){try{InstanceAddress.parse(value);throw new AssertionError("accepted "+value);}catch(IllegalArgumentException expected){}}
    public static void main(String[] args){
        eq(InstanceAddress.parse("https://map.example"),"https://map.example/");
        eq(InstanceAddress.parse("https://map.example/app/index.php"),"https://map.example/app/");
        String url="https://map.example:8443/carte/";
        String code="CT1."+Base64.getUrlEncoder().withoutPadding().encodeToString(url.getBytes(StandardCharsets.UTF_8));
        eq(InstanceAddress.parse(code),url);
        reject("http://map.example");reject("https://user:password@map.example/");reject("https://map.example/?token=abc");reject("https://map.example/#x");reject("CT1.invalid!");
        if(!InstanceAddress.sameOrigin("https://map.example/","https://map.example:443/a")) throw new AssertionError();
        if(InstanceAddress.sameOrigin("https://map.example/","https://bad.example/")||InstanceAddress.sameOrigin("https://map.example/","http://map.example/"))throw new AssertionError();
        System.out.println("Validation des adresses et codes OK");
    }
}
