package uz.yogo.app

import android.Manifest
import android.content.pm.PackageManager
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.onClick
import androidx.compose.ui.semantics.role
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.delay
import kotlinx.coroutines.withContext
import org.json.JSONObject
import uz.yogo.core.Voice

private val POINT = mapOf("accept" to "Qabul qildingiz", "decline" to "Rad etdingiz", "timeout" to "Javob bermadingiz", "cancel" to "Voz kechdingiz", "daily" to "Kunlik tiklanish", "manual" to "Dispetcher")
private fun signed(n: Long) = if (n > 0) "+$n" else "$n"
@Composable private fun Line(part: Float, c: Color) = Box(Modifier.fillMaxWidth().height(6.dp).background(C.line, CircleShape)) { Box(Modifier.fillMaxHeight().fillMaxWidth(part.coerceIn(0f, 1f)).background(c, CircleShape)) }

/** Faollik bali va kunlik, haftalik reja */
@Composable internal fun WorkPlan(back: () -> Unit) {
    var w by remember { mutableStateOf<JSONObject?>(null) }; val scope = rememberCoroutineScope(); LaunchedEffect(Unit) { scope.act { w = App.obj("/driver/work") } }
    Page(T("Reja va faollik"), back, plain = true) { val x = w ?: return@Page
        if (x.s("pause_until").isNotEmpty()) Tile(Modifier.fillMaxWidth(), C.redSoft) { Txt(T("Qisqa safar uchun {t} gacha buyurtma kelmaydi").replace("{t}", hm(x.s("pause_until"))), color = C.red) }
        val a = x.o("activity")
        if (a != null) { val low = a.l("points") < a.l("min"); val rules = a.o("rules")!!
            Card(gap = 12.dp) { Row(verticalAlignment = Alignment.CenterVertically) { Txt(T("Faollik bali"), Modifier.weight(1f), 18.sp, FontWeight.Medium); H("${a.l("points")}", size = 30.sp) }; Line(a.l("points").toFloat() / a.l("max").coerceAtLeast(1), if (low) C.red else C.go)
                Txt(T("{n} dan pastga tushsa buyurtma kelmaydi").replace("{n}", "${a.l("min")}"), size = 14.sp, color = if (low) C.red else C.muted)
                listOf("accept" to "Qabul qilsangiz", "decline" to "Rad etsangiz", "timeout" to "Javob bermasangiz", "cancel" to "Olib, voz kechsangiz").forEach { (k, n) -> KV(T(n), signed(rules.l(k)), true) } } }
        x.list("plans").forEach { p -> Card(gap = 12.dp) { Row(verticalAlignment = Alignment.CenterVertically) { Txt(p.s("name"), Modifier.weight(1f), 18.sp, FontWeight.Medium); Muted(T(if (p.s("period") == "day") "Bugun" else "Shu hafta"), size = 14.sp) }
            Line(p.i("done").toFloat() / p.i("n").coerceAtLeast(1), C.blue); Txt("${p.i("done")} / ${p.i("n")} ${T("ta safar")}", size = 17.sp, w = FontWeight.Medium)
            if (p.l("bonus") > 0) KV(T("Bajarsangiz bonus"), "+" + som(p.l("bonus")), true); if (p.l("fine") > 0) KV(T("Bajarmasangiz jarima"), "−" + som(p.l("fine")), true) } }
        if (x.b("ad_car")) Card { Txt(T("Mashinangizda reklama bor: buyurtma avval sizga keladi")) }
        val log = a?.list("log").orEmpty(); if (log.isNotEmpty()) Card { H(T("Ball tarixi"), size = 18.sp); log.forEach { e -> Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt(T(POINT[e.s("kind")] ?: ""), size = 15.sp); Muted(whenAt(e.s("at")) + e.s("note").let { if (it.isEmpty()) "" else " · $it" }, size = 13.sp) }; Txt(signed(e.l("delta")), w = FontWeight.SemiBold, color = if (e.l("delta") < 0) C.red else C.green) } } }
    }
}

/** Naqd yoki karta orqali to'ldirish so'rovi: pulni xodim tasdiqlaydi */
@Composable internal fun TopupAsk() {
    var v by remember { mutableStateOf<JSONObject?>(null) }; var ask by remember { mutableStateOf("") }; val scope = rememberCoroutineScope(); suspend fun load() { v = App.obj("/driver/topups") }; LaunchedEffect(Unit) { quiet { load() } }
    val x = v ?: return; if (x.list("methods").isEmpty() && x.list("list").isEmpty()) return
    Card { H(T("Naqd yoki karta orqali to‘ldirish"), size = 18.sp)
        x.list("methods").forEach { m -> Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt(T(if (m.s("id") == "cash") "Naqd" else "Karta"), w = FontWeight.Medium); Muted(m.s("text"), size = 14.sp) }; Spacer(Modifier.width(8.dp)); Btn(T("To‘ladim"), kind = "s") { ask = m.s("id") } } }
        x.list("list").forEach { p -> KV(som(p.l("amount")) + " · " + whenAt(p.s("at")), T(mapOf("new" to "Kutilmoqda", "paid" to "Tasdiqlandi", "rejected" to "Rad etildi")[p.s("status")] ?: "")); if (p.s("reason").isNotEmpty()) Muted(p.s("reason"), size = 13.sp) } }
    if (ask.isNotEmpty()) { var a by remember { mutableStateOf("") }; var n by remember { mutableStateOf("") }
        Sheet(T("To‘ldirish so‘rovi"), { ask = "" }) { Muted(T("Pulni bergandan keyin yuboring. Xodim tekshirib, hisobingizni to‘ldiradi.")); Field(a, T("Summa"), type = KeyboardType.Number) { a = it.filter(Char::isDigit).take(9) }; Field(n, T("Izoh")) { n = it.take(200) }
            Btn(T("Yuborish"), Modifier.fillMaxWidth(), enabled = (a.toLongOrNull() ?: 0) >= 1000) { val m = ask; scope.act { App.post("/driver/topups", json("amount" to a.toLong(), "method" to m, "note" to n)); ask = ""; App.toast = T("So‘rov yuborildi"); load() } } } }
}

/** Ratsiya: bosib turib gapirish, dispetcherga yoki hamma haydovchiga */
@Composable internal fun RadioPage(back: () -> Unit) {
    val scope = rememberCoroutineScope(); var l by remember { mutableStateOf(emptyList<JSONObject>()) }; var all by remember { mutableStateOf("") }; var rec by remember { mutableStateOf(false) }; var busy by remember { mutableStateOf(false) }; var secs by remember { mutableIntStateOf(0) }; var auto by remember { mutableStateOf(Voice.auto(App.ctx)) }; val max = App.config?.i("radio_secs")?.takeIf { it > 0 } ?: 30
    suspend fun load() { l = App.get("/driver/radio").rows() }
    LaunchedEffect(Unit) { scope.act { load() }; App.events.collect { (e, _) -> if (e == "radio") quiet { load() } } }
    val ask = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { App.toast = T(if (it) "Endi tugmani bosib turib gapiring" else "Mikrofonga ruxsat bering") }
    fun stop() { if (!rec) return; rec = false; val n = Voice.stop(); if (n == 0) { App.toast = T("Gapirish uchun bosib turing"); return }; busy = true; val to = all.isNotEmpty(); scope.act({ busy = false }) { withContext(Dispatchers.IO) { Voice.send(App.api, to, n.coerceAtMost(max)) }; load() } }
    fun start() { if (busy || rec) return; if (App.ctx.checkSelfPermission(Manifest.permission.RECORD_AUDIO) != PackageManager.PERMISSION_GRANTED) ask.launch(Manifest.permission.RECORD_AUDIO) else if (Voice.start(App.ctx)) { secs = 0; rec = true } else App.toast = T("Mikrofon band") }
    LaunchedEffect(rec) { while (rec) { delay(1000); secs++; if (secs >= max) stop() } }
    DisposableEffect(Unit) { onDispose { Voice.stop() } }
    Column(Modifier.fillMaxSize().background(C.card)) {
        Box(Modifier.weight(1f)) { Page(T("Ratsiya"), back, plain = true) { if (l.isEmpty()) Card { Muted(T("Hali gap yo‘q")) }
            l.asReversed().forEach { x -> val mine = x.l("user_id") == App.me?.l("id")
                Row(Modifier.fillMaxWidth(), if (mine) Arrangement.End else Arrangement.Start) { Row(Modifier.clip(RoundedCornerShape(18.dp)).background(if (mine) C.softOn else C.card).clickable(role = Role.Button) { Voice.play(App.ctx, App.api, x.l("id")) }.padding(10.dp).padding(end = 6.dp), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) {
                    Box(Modifier.size(42.dp).background(C.blue, CircleShape), Alignment.Center) { Ico("play", 20.dp, Color.White, T("Eshitish")) }; Column { Txt(if (mine) T("Siz") else x.s("name").ifEmpty { T("Dispetcher") }, size = 16.sp, w = FontWeight.Medium, max = 1); Muted("${x.i("secs")} s · ${hm(x.s("at"))}" + if (x.l("driver_id") == 0L) " · " + T("umumiy") else "", size = 13.sp) } } } } } }
        Column(Modifier.fillMaxWidth().navigationBarsPadding().padding(16.dp), Arrangement.spacedBy(12.dp)) { Segment(listOf("" to "Dispetcherga", "1" to "Hammaga"), all) { all = it }
            Row(Modifier.fillMaxWidth().height(84.dp).clip(RoundedCornerShape(24.dp)).background(if (rec) C.red else C.blue).pointerInput(Unit) { detectTapGestures(onPress = { start(); tryAwaitRelease(); stop() }) }.semantics(mergeDescendants = true) { role = Role.Button; onClick { if (rec) stop() else start(); true } }, Arrangement.Center, Alignment.CenterVertically) { Ico("mic", 30.dp, Color.White); Spacer(Modifier.width(12.dp)); Txt(if (rec) T("Gapiring…") + " $secs / $max" else T(if (busy) "Yuborilmoqda" else "Bosib turib gapiring"), size = 19.sp, w = FontWeight.SemiBold, color = Color.White) }
            Toggle(T("O‘zi eshittirsin"), auto) { auto = it; Voice.auto(App.ctx, it) } } }
}
