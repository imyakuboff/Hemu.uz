package uz.yogo.app

import android.annotation.SuppressLint
import android.content.Context
import android.content.SharedPreferences
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.TimeZone
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableSharedFlow
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import org.json.JSONArray
import org.json.JSONObject
import uz.yogo.core.Api
import uz.yogo.core.ApiException
import uz.yogo.core.LineService
import uz.yogo.core.Money
import uz.yogo.core.Notices
import uz.yogo.core.TripService

/** Nuqta: manzil nomi va koordinata */
data class P(val title: String, val lat: Double, val lng: Double) {
    fun json(): JSONObject = JSONObject().put("title", title).put("lat", lat).put("lng", lng)
}

// ---- JSON yordamchilari: null va yo'q kalit bir xil ko'riladi
fun JSONObject.s(k: String): String = if (isNull(k)) "" else optString(k)
fun JSONObject.i(k: String): Int = optInt(k)
fun JSONObject.l(k: String): Long = optLong(k)
fun JSONObject.b(k: String): Boolean = if (opt(k) is Number) optInt(k) != 0 else optBoolean(k)
fun JSONObject.o(k: String): JSONObject? = optJSONObject(k)
fun JSONObject.list(k: String): List<JSONObject> = optJSONArray(k).objects()
fun JSONArray?.objects(): List<JSONObject> = if (this == null) emptyList() else (0 until length()).mapNotNull { optJSONObject(it) }
fun JSONObject.point(k: String): P? = o(k)?.let { P(it.s("title"), it.optDouble("lat"), it.optDouble("lng")) }
fun Any?.rows(): List<JSONObject> = (this as? JSONArray).objects()
fun json(vararg p: Pair<String, Any?>): JSONObject = JSONObject().apply { p.forEach { (k, v) -> if (v != null) put(k, v) } }
fun List<P>.arr(): JSONArray = JSONArray().also { a -> forEach { a.put(it.json()) } }
/** Yo'l chizig'i: [[lat,lng],...] */
fun JSONObject.line(k: String): List<P> = optJSONArray(k)?.let { a -> (0 until a.length()).map { val x = a.getJSONArray(it); P("", x.getDouble(0), x.getDouble(1)) } } ?: emptyList()

fun som(n: Long): String = Money.som(n)
fun som(n: Int): String = Money.som(n.toLong())

private fun fmt(p: String, utc: Boolean) = SimpleDateFormat(p, Locale.US).apply { if (utc) timeZone = TimeZone.getTimeZone("UTC") }
fun utc(s: String): Date? = runCatching { fmt("yyyy-MM-dd HH:mm:ss", true).parse(s) }.getOrNull()
fun whenAt(s: String): String = utc(s)?.let { fmt("dd.MM, HH:mm", false).format(it) } ?: ""
fun hm(s: String): String = utc(s)?.let { fmt("HH:mm", false).format(it) } ?: ""
fun iso(d: Date): String = fmt("yyyy-MM-dd'T'HH:mm:ss'Z'", true).format(d)
fun local(d: Date): String = fmt("dd.MM, HH:mm", false).format(d)

/** Tarjima: o'zbekcha matnning o'zi kalit */
fun T(s: String): String = App.dict[s]?.getOrNull(if (App.lang == "ru") 0 else 1)?.takeIf { App.lang != "uz" && it.isNotEmpty() } ?: s

/** Ilova holati: hisob, sozlamalar, server bilan aloqa */
@SuppressLint("StaticFieldLeak") // faqat applicationContext saqlanadi
object App {
    val role: String = BuildConfig.ROLE
    lateinit var ctx: Context; private set
    private lateinit var prefs: SharedPreferences
    var base = BuildConfig.BASE_URL
    lateinit var api: Api; private set
    var dict: Map<String, List<String>> = emptyMap(); private set

    var me by mutableStateOf<JSONObject?>(null)
    var config by mutableStateOf<JSONObject?>(null); private set
    var lang by mutableStateOf("uz"); private set
    var dark by mutableStateOf<Boolean?>(null); private set
    var toast by mutableStateOf<String?>(null)
    /** Bildirishnoma bosilganda ochiladigan sahifa */
    var open by mutableStateOf("")
    /** Push xabarlarni telefon bildirishnomasiga chiqaradi; ruxsat bo'lmasa ilova ichida ko'rsatamiz */
    suspend fun notices(title: String) { withContext(Dispatchers.IO) { Notices.check(ctx) }; if (title.isNotEmpty() && !ctx.getSystemService(android.app.NotificationManager::class.java).areNotificationsEnabled()) toast = title }
    /** Go xizmatidan kelgan jonli hodisalar */
    val events = MutableSharedFlow<Pair<String, JSONObject>>(extraBufferCapacity = 64)

    fun init(c: Context) {
        ctx = c.applicationContext
        prefs = ctx.getSharedPreferences(LineService.PREFS, Context.MODE_PRIVATE)
        api = Api(base)
        api.token = prefs.getString("token", "")
        dict = ctx.assets.open("lang.txt").bufferedReader().readLines().mapNotNull { l -> l.split('|').takeIf { it.size == 3 }?.let { it[0] to it.drop(1) } }.toMap()
        setLanguage(prefs.getString("lang", null) ?: Locale.getDefault().language.takeIf { it in listOf("uz", "ru", "en") } ?: "uz")
        dark = if (prefs.contains("dark")) prefs.getBoolean("dark", false) else null
        prefs.edit().putString("base", base).apply()
        Notices.schedule(ctx)
    }

    private fun uid() { prefs.edit().putLong("uid", me?.l("id") ?: 0).apply() }
    val logged get() = me != null
    val hasToken get() = api.token.isNotEmpty()
    fun on(f: String): Boolean = config?.o("features")?.b(f) == true
    fun classes(kind: String): List<JSONObject> = config?.list("classes").orEmpty().filter { it.s("kind") == kind }
    /** Haydovchi mashinasi klasslari: yengil va yuk mashinalari */
    fun carClasses() = classes("taxi") + classes("cargo")
    fun name(x: JSONObject): String = x.s(lang).ifEmpty { x.s("name_$lang") }.ifEmpty { x.s("uz") }.ifEmpty { x.s("name_uz") }

    /** Jonli xizmat manzili. Lokal sinovda 127.0.0.1 o'rniga server kompyuteri olinadi */
    val rt: String get() {
        val r = config?.s("rt").orEmpty(); val host = java.net.URI(base).host
        return if (host != null && Regex("//(127\\.0\\.0\\.1|localhost)").containsMatchIn(r)) r.replace("127.0.0.1", host).replace("localhost", host) else r
    }

    suspend fun call(method: String, path: String, body: JSONObject? = null): Any? = withContext(Dispatchers.IO) { api.call(method, path, body) }
    suspend fun get(path: String): Any? = call("GET", path)
    suspend fun obj(path: String): JSONObject = call("GET", path) as? JSONObject ?: JSONObject()
    suspend fun post(path: String, body: JSONObject = JSONObject()): Any? = call("POST", path, body)

    suspend fun load() {
        config = obj("/config")
        prefs.edit().putString("rt", rt).apply()
        if (hasToken) try { me = obj("/me"); uid() } catch (e: ApiException) { if (e.code != "net" && e.code != "server") forget() else throw e }
    }
    /** Shu kalit birinchi marta so'ralsa true */
    fun once(k: String): Boolean = !prefs.getBoolean(k, false).also { prefs.edit().putBoolean(k, true).apply() }
    suspend fun refresh() { me = obj("/me") }

    fun enter(r: JSONObject) { Notices.reset(ctx); api.token = r.s("token"); prefs.edit().putString("token", r.s("token")).apply(); me = r.o("user"); uid() }
    suspend fun logout() { try { post("/auth/logout") } catch (_: ApiException) { /* server o'chiq bo'lsa ham chiqamiz */ }; forget() }
    fun forget() { if (role != "client") LineService.stop(ctx) else TripService.stop(ctx); Notices.reset(ctx); api.token = ""; prefs.edit().remove("token").apply(); me = null }

    internal fun forgetForTest() { config = null; forget() }
    fun setLanguage(l: String) { lang = l; api.setLang(l); prefs.edit().putString("lang", l).apply() }
    fun setDarkMode(d: Boolean) { dark = d; prefs.edit().putBoolean("dark", d).apply() }
}

/** Amalni bajaradi, xatoni foydalanuvchiga ko'rsatadi */
fun CoroutineScope.act(done: () -> Unit = {}, f: suspend () -> Unit) = launch {
    try { f() } catch (e: CancellationException) { throw e } catch (e: ApiException) { App.toast = e.message } finally { done() }
}
/** Fon yangilashi: xato bo'lsa jim o'tadi, keyingi safar yana urinadi */
suspend fun quiet(f: suspend () -> Unit) { try { f() } catch (_: ApiException) { /* tarmoq uzilgan */ } }
