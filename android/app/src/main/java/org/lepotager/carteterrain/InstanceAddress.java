package org.lepotager.carteterrain;

import java.net.URI;
import java.nio.charset.StandardCharsets;
import java.util.Base64;
import java.util.Locale;

final class InstanceAddress {
    private InstanceAddress() {}
    static String parse(String raw) {
        if (raw == null) throw new IllegalArgumentException("Adresse manquante.");
        String value = raw.trim();
        if (value.length() > 6000) throw new IllegalArgumentException("Code trop long.");
        if (value.startsWith("CT1.")) {
            try { value = new String(Base64.getUrlDecoder().decode(value.substring(4)), StandardCharsets.UTF_8); }
            catch (IllegalArgumentException ex) { throw new IllegalArgumentException("Code de synchronisation invalide."); }
        }
        if (value.length() > 2048) throw new IllegalArgumentException("Adresse trop longue.");
        try {
            URI uri = URI.create(value).normalize();
            if (!"https".equalsIgnoreCase(uri.getScheme()) || uri.getHost() == null ||
                uri.getRawUserInfo() != null || uri.getRawQuery() != null || uri.getRawFragment() != null ||
                uri.getPort() > 65535 || uri.getPort() == 0) throw new IllegalArgumentException();
            String path = uri.getRawPath();
            if (path == null || path.isEmpty()) path = "/";
            if (path.endsWith("/index.php")) path = path.substring(0, path.length() - "index.php".length());
            if (!path.endsWith("/")) path += "/";
            // Keep the original escaped path, never resolve it as a new authority.
            return "https://" + uri.getRawAuthority() + path;
        } catch (IllegalArgumentException ex) { throw new IllegalArgumentException("Indique une adresse HTTPS valide, sans identifiant ni paramètres."); }
    }
    static boolean sameOrigin(String first, String second) {
        try {
            URI a = URI.create(first), b = URI.create(second);
            return "https".equalsIgnoreCase(a.getScheme()) && "https".equalsIgnoreCase(b.getScheme()) &&
                a.getHost() != null && a.getHost().equalsIgnoreCase(b.getHost()) &&
                a.getRawUserInfo() == null && b.getRawUserInfo() == null &&
                (a.getPort() == -1 ? 443 : a.getPort()) == (b.getPort() == -1 ? 443 : b.getPort());
        } catch (IllegalArgumentException ex) { return false; }
    }
}
