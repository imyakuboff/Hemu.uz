package uz.yogo.app

import android.Manifest
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.LifecycleStartEffect
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import org.json.JSONObject
import uz.yogo.core.ApiException
import uz.yogo.core.Live

class MainActivity : ComponentActivity() {
    override fun onNewIntent(intent: Intent) { super.onNewIntent(intent); page(intent) }
    private fun page(i: Intent) { i.getStringExtra(uz.yogo.core.Notices.GO)?.takeIf { it.matches(Regex("home|notices|(ride|notice)/\\d{1,10}")) }?.let { App.open = it } }
    override fun onCreate(savedInstanceState: Bundle?) { super.onCreate(savedInstanceState); App.init(this); if (savedInstanceState == null) page(intent); enableEdgeToEdge(); setContent { YogoTheme { Root() } } }
}

/** Sahifalar to'plami: "home", "ride/12", "wallet"... */
class Nav { val stack = mutableStateListOf("home"); val top get() = stack.last(); fun go(p: String) { if (top != p) stack.add(p) }; fun back() { if (stack.size > 1) stack.removeAt(stack.lastIndex) }; fun home() { stack.clear(); stack.add("home") } }

fun openUri(s: String): Boolean = try { App.ctx.startActivity(Intent(if (s.startsWith("tel:")) Intent.ACTION_DIAL else Intent.ACTION_VIEW, Uri.parse(s)).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)); true } catch (_: android.content.ActivityNotFoundException) { App.toast = s; false }
fun share(s: String) = App.ctx.startActivity(Intent.createChooser(Intent(Intent.ACTION_SEND).setType("text/plain").putExtra(Intent.EXTRA_TEXT, s), null).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))

@Composable fun Root(nav: Nav = remember { Nav() }) {
    var err by remember { mutableStateOf<String?>(null) }; var tryNo by remember { mutableIntStateOf(0) }; val scope = rememberCoroutineScope()
    LaunchedEffect(tryNo) { err = null; try { App.load() } catch (e: ApiException) { err = e.message } }
    if (App.logged) { Listen(); AskPush() }
    LaunchedEffect(App.open, App.logged) { val p = App.open; if (p.isNotEmpty() && App.logged) { App.open = ""; if (p == "home" || (App.role != "client" && !p.startsWith("notice"))) nav.home() else nav.go(p) } }
    BackHandler(nav.stack.size > 1) { nav.back() }
    Box(Modifier.fillMaxSize().background(C.page)) {
        when {
            err != null -> Column(Modifier.align(Alignment.Center).padding(32.dp), Arrangement.spacedBy(16.dp), Alignment.CenterHorizontally) { Txt(err!!); Btn(T("Qayta urinish")) { tryNo++ } }
            App.config == null || (App.hasToken && !App.logged) -> CircularProgressIndicator(Modifier.align(Alignment.Center), color = C.blue)
            App.role == "client" -> ClientScreens(nav)
            !App.logged -> Login {}
            else -> DriverScreens(nav)
        }
        App.toast?.let { s -> LaunchedEffect(s) { delay(3500); if (App.toast == s) App.toast = null }
            Txt(s, Modifier.align(Alignment.TopCenter).statusBarsPadding().padding(16.dp).background(Color(0xFF162438), RoundedCornerShape(14.dp)).padding(horizontal = 18.dp, vertical = 12.dp), color = Color.White) }
    }
}

/** Bildirishnoma ruxsati bir marta so'raladi */
@Composable private fun AskPush() {
    val ask = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) {}
    LaunchedEffect(Unit) { if (Build.VERSION.SDK_INT >= 33 && App.ctx.checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED && App.once("push_asked")) ask.launch(Manifest.permission.POST_NOTIFICATIONS) }
}

/** Ekran ochiq paytda jonli hodisalarni eshitadi */
@Composable private fun Listen() {
    val scope = rememberCoroutineScope(); val id = App.me?.l("id") ?: 0; val rt = App.rt
    LifecycleStartEffect(id, rt) { val l = if (rt.isEmpty()) null else Live(App.api, rt) { e, d -> runCatching { JSONObject(d) }.getOrNull()?.let { App.events.tryEmit(e to it) } }; onStopOrDispose { l?.close() } }
    LaunchedEffect(id) { App.notices("") }
    LaunchedEffect(id) { App.events.collect { (e, x) -> if (e == "notice") scope.launch { App.notices(x.s("title")); quiet { App.refresh() } } } }
}

/** Kirish: telefon va SMS kodi */
@Composable fun Login(back: (() -> Unit)? = null, done: () -> Unit) {
    val mail = App.config?.s("login") == "email"; var email by remember { mutableStateOf("") }; var phone by remember { mutableStateOf("+998") }; var name by remember { mutableStateOf("") }; var ref by remember { mutableStateOf("") }; var code by remember { mutableStateOf("") }; var sent by remember { mutableStateOf(false) }; var busy by remember { mutableStateOf(false) }; val scope = rememberCoroutineScope()
    fun run(f: suspend () -> Unit) { busy = true; scope.act({ busy = false }, f) }
    Page(if (App.role == "client") T("Kirish") else T(if (App.role == "driver") "Haydovchi bo‘ling" else "Kuryer bo‘ling"), back, { Langs() }) {
        Car(when (App.role) { "client" -> "comfort"; "driver" -> "economy"; else -> "scooter" }, Modifier.fillMaxWidth().height(190.dp))
        if (!sent) {
            if (mail) Field(email, T("Email (Gmail)"), type = KeyboardType.Email) { email = it.trim().take(120) }
            Field(phone, T("Telefon raqamingiz"), type = KeyboardType.Phone) { phone = it }
            Field(name, T("Ismi")) { name = it.take(80) }
            if (App.role == "client" && App.on("referral")) Field(ref, T("Taklif kodi")) { ref = it.trim().take(10) }
            Btn(T("Kod olish"), Modifier.fillMaxWidth(), enabled = !busy && phone.count { it.isDigit() } >= 12 && (!mail || email.contains("@"))) { run { val r = App.post("/auth/code", json("phone" to phone, "email" to email)) as? JSONObject; r?.s("dev_code")?.takeIf { it.isNotEmpty() }?.let { code = it }; sent = true } }
        } else {
            Muted(if (mail) T("Kod shu manzilga yuborildi") + ": " + email else phone, size = 16.sp)
            if (mail) Muted(T("Xat ko‘rinmasa, «Spam» papkasini ham qarang"))
            Field(code, T(if (mail) "Emaildagi kod" else "SMS dagi kod"), type = KeyboardType.Number) { code = it.filter(Char::isDigit).take(8) }
            Btn(T("Tasdiqlash"), Modifier.fillMaxWidth(), enabled = !busy && code.length >= 4) { run { App.enter(App.post("/auth/verify", json("phone" to phone, "email" to email, "code" to code, "role" to App.role, "name" to name, "ref" to ref)) as JSONObject); done() } }
            Btn(T(if (mail) "Orqaga qaytib o‘zgartirish" else "Raqamni o‘zgartirish"), Modifier.fillMaxWidth(), "s") { sent = false; code = "" }
        }
    }
}
@Composable fun Langs() = Row(horizontalArrangement = Arrangement.spacedBy(4.dp)) { listOf("uz", "ru", "en").forEach { l -> Chip(l.uppercase(), App.lang == l) { App.setLanguage(l) } } }
