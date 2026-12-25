package chat.simplex.app
import java.security.MessageDigest
/** Compatibility entry point for existing notification routing. */
class VergerActivity : org.lepotager.carteterrain.MainActivity()
object VergerUnreadBadge {
  fun linkHash(link: String): String = MessageDigest.getInstance("SHA-256").digest(link.toByteArray(Charsets.UTF_8)).joinToString("") { "%02x".format(it.toInt() and 0xff) }
  fun matches(authorizedHash: String?, storedHash: String?): Boolean = !authorizedHash.isNullOrBlank() && authorizedHash == storedHash
  fun count(authorizedHash: String?, storedHash: String?, active: Boolean, unread: Int): Int =
    if (active && matches(authorizedHash, storedHash)) unread.coerceAtLeast(0) else 0
  fun label(count: Int): String = when { count <= 0 -> ""; count > 99 -> "99+"; else -> count.toString() }
}
