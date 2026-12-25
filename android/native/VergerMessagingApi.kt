package chat.simplex.app

import android.app.Activity
import android.content.Intent
import android.webkit.CookieManager
import android.widget.Toast
import chat.simplex.common.VergerGroupPolicy
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL
import java.net.URLEncoder
import java.util.UUID

/** Native-only session authorization. No JavaScript bridge exposes chat keys or session cookies. */
object CarteTerrainChatBridge {
  @JvmStatic fun open(activity: Activity, instance: String, create: Boolean) {
    Thread {
      try {
        val prefs = activity.getSharedPreferences("ct-native-chat", Activity.MODE_PRIVATE)
        val device = synchronized(prefs) {
          prefs.getString("device", null) ?: UUID.randomUUID().toString().also {
            check(prefs.edit().putString("device", it).commit())
          }
        }
        val token = UUID.randomUUID().toString()
        val info = VergerMessagingApi.attach(token, instance, device)
        val organization = info.getString("organizationId")
        val account = info.getString("accountId")
        val binding = "$organization:$account"
        synchronized(prefs) {
          val previous = prefs.getString("binding", null)
          check(previous == null || previous == binding) {
            "La messagerie locale appartient à un autre compte. Utilisez son appareil ou son profil Android."
          }
          check(prefs.edit().putString("binding", binding).commit())
        }
        var registry = info
        if (create && info.optString("state") != "ready") {
          check(info.optBoolean("admin")) { "Seul un administrateur peut créer l’espace." }
          registry = VergerMessagingApi.request(token, "POST", "/reserve", JSONObject().put("device", device))
        }
        val link = if (registry.isNull("link")) null else registry.optString("link").takeIf { it.isNotBlank() }
        check(link == null || VergerGroupPolicy.isGroupInvitation(link)) { "Invitation invalide." }
        val canCreate = create && registry.optBoolean("canCreate") && link == null
        check(link != null || canCreate) { "L’administrateur doit créer l’espace messagerie." }
        activity.runOnUiThread {
          if (!activity.isFinishing && !activity.isDestroyed) {
            VergerChatAuthorization.grant(organization, canCreate, "#205b50", null, token, device, link,
              canRecoverExisting = canCreate && registry.optString("state") == "reserved",
              registryState = registry.optString("state", "missing"))
            activity.startActivity(Intent(activity, MainActivity::class.java))
          }
        }
      } catch (error: Exception) {
        activity.runOnUiThread {
          if (!activity.isFinishing && !activity.isDestroyed)
            Toast.makeText(activity, error.message ?: "Messagerie indisponible.", Toast.LENGTH_LONG).show()
        }
      }
    }.start()
  }
}

internal object VergerMessagingApi {
  private data class Session(val endpoint: String, val device: String, var account: String = "", var csrf: String = "")
  private val sessions = java.util.concurrent.ConcurrentHashMap<String, Session>()
  private fun encode(value: String) = URLEncoder.encode(value, "UTF-8")
  fun attach(token: String, instance: String, device: String): JSONObject {
    check(instance.startsWith("https://") && instance.endsWith("/"))
    sessions.clear()
    sessions[token] = Session(instance + "?ct_native_messaging=1", device)
    return request(token)
  }
  fun request(token: String, method: String = "GET", suffix: String = "", body: JSONObject? = null): JSONObject {
    val session = sessions[token] ?: error("Reconnectez-vous à Carte Terrain.")
    // Refresh a short-lived reservation after a slow local profile/group setup.
    if (method == "PUT") request(token, "POST", "/reserve", JSONObject())
    synchronized(session) {
      val connection = URL(session.endpoint).openConnection() as HttpURLConnection
      try {
        connection.instanceFollowRedirects = false
        connection.connectTimeout = 8000
        connection.readTimeout = 8000
        connection.setRequestProperty("Accept", "application/json")
        val cookie = CookieManager.getInstance().getCookie(session.endpoint) ?: error("Reconnectez-vous à Carte Terrain.")
        connection.setRequestProperty("Cookie", cookie)
        if (method != "GET") {
          val operation = when { suffix == "/reserve" -> "reserve"; suffix == "/report" -> "report"; method == "PUT" -> "publish"; else -> error("Operation invalide") }
          val values = mapOf("csrf" to session.csrf, "device" to session.device, "operation" to operation, "link" to (body?.optString("link") ?: ""))
          connection.requestMethod = "POST"
          connection.doOutput = true
          connection.setRequestProperty("Content-Type", "application/x-www-form-urlencoded; charset=UTF-8")
          connection.outputStream.use { it.write(values.entries.joinToString("&") { encode(it.key) + "=" + encode(it.value) }.toByteArray(Charsets.UTF_8)) }
        }
        val status = connection.responseCode
        if (status !in 200..299) error(if (status == 409) "La création est déjà réservée à un autre appareil." else "Accès à la messagerie refusé ou indisponible (HTTP $status).")
        val raw = connection.inputStream.bufferedReader(Charsets.UTF_8).use { it.readText() }
        check(raw.length <= 32768)
        val result = JSONObject(raw)
        val account = result.getString("accountId")
        check(session.account.isEmpty() || session.account == account) { "Compte modifié. Reconnectez-vous." }
        session.account = account
        session.csrf = result.getString("csrf")
        return result
      } finally { connection.disconnect() }
    }
  }
}
