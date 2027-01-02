package uz.yogo.app

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import java.net.URLEncoder
import java.util.Calendar
import java.util.Date
import java.util.TimeZone
import kotlin.math.abs
import kotlinx.coroutines.delay
import org.json.JSONObject
import uz.yogo.core.Radar

val KINDS = mapOf("topup" to "To‘ldirish", "hold" to "Safar uchun band", "unhold" to "Bandlik qaytdi", "ride" to "Safar", "ride_fix" to "Safar farqi", "commission" to "Komissiya", "cancel_fee" to "Bekor qilish haqi", "payout" to "Pul yechish", "payout_back" to "Yechish qaytdi", "tip" to "Choychaqa", "cashback" to "Safar bonusi", "bonus_pay" to "Bonus bilan to‘lov", "bonus_back" to "Bonus qaytdi", "referral" to "Do‘st uchun", "promise" to "Kechikkanimiz uchun", "refund" to "Pul qaytarish", "manual" to "Qo‘lda", "subscription" to "Obuna", "pass" to "Doimiy narx", "fleet_fee" to "Avtopark badali", "goal" to "Maqsad uchun", "go_task" to "Obuna va ulashish", "go_day" to "Komissiyasiz kun", "trip" to "Reys", "trip_hold" to "Reys uchun to‘lov", "trip_back" to "Reys puli qaytdi", "plan_bonus" to "Reja bonusi", "plan_fine" to "Reja jarimasi", "short_fine" to "Qisqa safar jarimasi")
/** Narx tarkibi */
val LINES = mapOf("base" to "Chaqirish", "km" to "Masofa", "min" to "Vaqt", "stops" to "To‘xtashlar", "min_price" to "Minimal narxgacha", "night" to "Tungi vaqt", "surge" to "Yuqori talab", "round" to "Yaxlitlash", "fixed" to "Qat’iy narx")

/** Safar yoki yordam yozishmasi */
@Composable fun ChatPage(room: String, back: () -> Unit) {
    val quick = when { room.startsWith("ride") -> if (App.role == "client") listOf("Salom, chiqyapman", "2 daqiqa kuting", "Kirish oldidaman") else listOf("Yetib keldim", "Tirbandlikdaman", "2 daqiqa kuting"); room.startsWith("desk") -> listOf("Yetib keldim", "Tirbandlikdaman"); else -> emptyList() }
    var list by remember { mutableStateOf(emptyList<JSONObject>()) }; var text by remember { mutableStateOf("") }; val scope = rememberCoroutineScope(); val st = rememberLazyListState()
    suspend fun load() { val r = App.get("/chat/$room?after=${list.lastOrNull()?.l("id") ?: 0}").rows(); val last = list.lastOrNull()?.l("id") ?: 0; list = list + r.filter { it.l("id") > last } }
    fun send(s: String) { if (s.isNotBlank()) scope.act { App.post("/chat/$room", json("text" to s)); if (s == text) text = ""; load() } }
    LaunchedEffect(room) { while (true) { quiet { load() }; delay(4000) } }
    LaunchedEffect(room) { App.events.collect { if (it.first == "message") quiet { load() } } }
    LaunchedEffect(list.size) { if (list.isNotEmpty()) st.animateScrollToItem(list.lastIndex) }
    Column(Modifier.fillMaxSize().background(C.card).statusBarsPadding().navigationBarsPadding().imePadding()) {
        Row(Modifier.padding(8.dp), verticalAlignment = Alignment.CenterVertically) { IcoBtn("back", T("Orqaga"), bg = Color.Transparent, on = back); H(T("Xabar")) }
        LazyColumn(Modifier.weight(1f).fillMaxWidth(), st, PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            items(list, { it.l("id") }) { m -> val mine = m.l("user_id") == App.me?.l("id")
                Box(Modifier.fillMaxWidth(), if (mine) Alignment.CenterEnd else Alignment.CenterStart) { Column(Modifier.widthIn(max = 290.dp).background(if (mine) C.blue else C.soft, RoundedCornerShape(16.dp)).padding(horizontal = 14.dp, vertical = 9.dp)) { Txt(m.s("text"), color = if (mine) Color.White else C.ink); Txt(hm(m.s("at")), size = 11.sp, color = if (mine) Color(0xFFDCE8F8) else C.muted) } } }
        }
        if (quick.isNotEmpty()) Chips(Modifier.padding(horizontal = 16.dp)) { quick.forEach { q -> Chip(T(q)) { send(T(q)) } } }
        Row(Modifier.padding(16.dp), Arrangement.spacedBy(8.dp), Alignment.CenterVertically) { Field(text, T("Xabar"), Modifier.weight(1f)) { text = it.take(1000) }; IcoBtn("check", T("Yuborish"), bg = C.blue, tint = Color.White) { send(text) } }
    }
}

@Composable fun Chips(m: Modifier = Modifier, content: @Composable RowScope.() -> Unit) = Row(m.fillMaxWidth().horizontalScroll(rememberScrollState()), Arrangement.spacedBy(8.dp), Alignment.CenterVertically, content)

/** Tayyor sabablardan birini tanlab bekor qilish. Serverga o'zbekcha nomi ketadi: hisobotda bitta bo'lsin */
@Composable fun Why(who: String, title: String, yes: String, close: () -> Unit, on: (String) -> Unit) {
    val l = App.config?.o("reasons")?.list(who).orEmpty(); var w by remember { mutableStateOf("") }
    Sheet(title, close) { l.forEach { x -> Chip(App.name(x), w == x.s("uz"), Modifier.fillMaxWidth()) { w = x.s("uz") } }
        Btn(yes, Modifier.fillMaxWidth(), "d", enabled = l.isEmpty() || w.isNotEmpty()) { on(w); close() }; Btn(T("Yo‘q"), Modifier.fillMaxWidth(), "s", on = close) }
}

/** Manzil qidirish: ro'yxat, saqlangan joylar, joriy joy yoki xaritadan tanlash */
@Composable fun PlaceSearch(title: String, near: P?, back: () -> Unit, onMap: (() -> Unit)? = null, from: P? = null, editFrom: () -> Unit = {}, pick: (P) -> Unit) {
    var q by remember { mutableStateOf("") }; var list by remember { mutableStateOf(emptyList<P>()) }; var saved by remember { mutableStateOf(emptyList<JSONObject>()) }; val here = rememberHere(); val scope = rememberCoroutineScope()
    LaunchedEffect(Unit) { if (App.logged) quiet { saved = App.get("/me/places").rows() } }
    LaunchedEffect(q) { delay(300); if (q.isNotEmpty() && q.length < 2) return@LaunchedEffect; quiet { list = App.get("/places/suggest?q=${URLEncoder.encode(q, "UTF-8")}" + (near?.let { "&lat=${it.lat}&lng=${it.lng}" } ?: "")).rows().map { P(it.s("title"), it.optDouble("lat"), it.optDouble("lng")) } } }
    Page(title, back) {
        if (from != null) Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).background(C.soft).clickable(onClick = editFrom).padding(horizontal = 14.dp, vertical = 14.dp), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) { Dot(false); Txt(from.title, max = 1) }
        Field(q, T("Manzilni yozing")) { q = it }
        Chips { Chip(T("Mening joyim")) { here { la, ln -> scope.act { pick(reverse(la, ln)) } } }; if (onMap != null) Chip(T("Xaritadan tanlash")) { onMap() } }
        if (q.isEmpty()) saved.forEach { p -> Place(if (p.s("kind") == "home") "home" else "pin", T(mapOf("home" to "Uy", "work" to "Ish")[p.s("kind")] ?: p.s("title")), p.s("title")) { pick(P(p.s("title"), p.optDouble("lat"), p.optDouble("lng"))) } }
        list.forEach { p -> Place("pin", p.title) { pick(p) } }
    }
}
@Composable fun Place(icon: String, a: String, b: String = "", on: () -> Unit) = Row(Modifier.fillMaxWidth().heightIn(min = 52.dp).clickable(onClick = on), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) { Ico(if (icon == "pin") "spot" else icon, 24.dp, if (C.dark) C.muted else Color(0xFFC9CCD2)); Column { Txt(a, size = 16.sp, max = 2); if (b.isNotEmpty() && b != a) Muted(b, max = 1) } }
suspend fun reverse(la: Double, ln: Double): P { val r = App.obj("/places/reverse?lat=$la&lng=$ln"); return P(r.s("title"), la, ln) }

/** Hisob harakatlari ro'yxati */
@Composable fun History(rows: List<JSONObject>) { if (rows.isEmpty()) Muted(T("Hali yo‘q")); rows.forEach { x -> val a = x.l("amount")
    Row(Modifier.fillMaxWidth().padding(vertical = 4.dp), verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt(T(KINDS[x.s("kind")] ?: x.s("kind")) + if (x.l("ride_id") > 0) " №${x.l("ride_id")}" else ""); Muted(whenAt(x.s("at")) + if (x.s("account") == "bonus") " · " + T("Bonus") else "") }; Txt((if (a > 0) "+" else "") + (if (x.s("account") == "go") "$a Go" else som(a)), w = FontWeight.SemiBold, color = if (a > 0) C.green else C.ink) } } }

@Composable fun TopUp(close: () -> Unit) { var sum by remember { mutableStateOf("50000") }; val scope = rememberCoroutineScope(); val pay = App.config?.optJSONArray("pay"); val n = pay?.length() ?: 0
    Sheet(T("To‘ldirish"), close) { if (n == 0) Txt(T("To‘lov tizimi hali ulanmagan")) else { Field(sum, T("Summa"), type = KeyboardType.Number) { sum = it.filter(Char::isDigit).take(9) }; for (i in 0 until n) { val g = pay!!.getString(i); Btn(if (g == "payme") "Payme" else "Click", Modifier.fillMaxWidth(), enabled = (sum.toLongOrNull() ?: 0) >= 1000) { scope.act { openUri((App.post("/me/wallet", json("gateway" to g, "amount" to sum.toLong())) as JSONObject).s("url")); close() } } } } }
}

/** Kun va soat tanlash (qurilma vaqti) */
@OptIn(ExperimentalMaterial3Api::class)
@Composable fun WhenPicker(close: () -> Unit, pick: (Date) -> Unit) {
    val day = rememberDatePickerState(System.currentTimeMillis() + TimeZone.getDefault().rawOffset); val soon = Calendar.getInstance().apply { add(Calendar.HOUR, 1) }; val tm = rememberTimePickerState(soon[Calendar.HOUR_OF_DAY], 0, true); var second by remember { mutableStateOf(false) }
    DatePickerDialog(close, { TextButton({ if (!second) second = true else { val d = Calendar.getInstance(TimeZone.getTimeZone("UTC")).apply { timeInMillis = day.selectedDateMillis ?: 0 }; pick(Calendar.getInstance().apply { clear(); set(d[Calendar.YEAR], d[Calendar.MONTH], d[Calendar.DAY_OF_MONTH], tm.hour, tm.minute) }.time); close() } }, enabled = day.selectedDateMillis != null) { Text(T(if (second) "Saqlash" else "Davom etish")) } }) { if (second) Box(Modifier.fillMaxWidth().padding(24.dp), Alignment.Center) { TimePicker(tm) } else DatePicker(day) }
}

@Composable fun Notices(nav: Nav) { var l by remember { mutableStateOf<List<JSONObject>?>(null) }; LaunchedEffect(Unit) { quiet { l = App.get("/me/notices").rows(); App.post("/me/notices/seen"); App.refresh() } }
    Page(T("Bildirishnomalar"), nav::back) { l?.forEach { x -> Tile(Modifier.fillMaxWidth(), if (x.b("seen")) C.field else C.soft, on = { nav.go("notice/${x.l("id")}") }) { Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(10.dp), Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt(x.s("title"), w = FontWeight.SemiBold, max = 2); if (x.s("text").isNotEmpty()) Txt(x.s("text"), color = C.muted, max = 2); Muted(whenAt(x.s("at"))) }; Ico("next", 18.dp, C.muted) } } }; if (l?.isEmpty() == true) Muted(T("Hali yo‘q")) } }

/** Atrofdagi radarlar xaritada: 4 km ichida, eng ko'pi 60 ta */
fun cams(me: Pin?): List<Pin> = if (me == null || !App.on("radar")) emptyList() else Radar.all.asSequence().filter { abs(it[0] - me.lat) < .036 && abs(it[1] - me.lng) < .048 }.take(60).map { Pin(it[0], it[1], "cam" + it[2].toInt().let { k -> if (k > 0) "$k" else "" }) }.toList()

/** Oldinda radar: belgi, masofa, oshirilgan bo'lsa haydovchining tezligi */
@Composable fun RadarSign(m: Modifier) { var h by remember { mutableStateOf<Radar.Hit?>(null) }; LaunchedEffect(Unit) { while (true) { h = Radar.hit?.takeIf { it.fresh() && App.on("radar") }; kotlinx.coroutines.delay(700) } }
    h?.let { v -> val bad = v.fast(); Row(m.background(if (bad) C.red else C.card, CircleShape).padding(start = 6.dp, end = 18.dp, top = 6.dp, bottom = 6.dp), Arrangement.spacedBy(10.dp), Alignment.CenterVertically) {
        Box(Modifier.size(46.dp).background(Color(0xFFD63A3F), CircleShape).then(if (bad) Modifier.border(2.dp, Color.White, CircleShape) else Modifier).padding(6.dp).background(Color.White, CircleShape), Alignment.Center) { Txt(if (v.kmh > 0) "${v.kmh}" else "?", size = if (v.kmh > 99) 14.sp else 17.sp, w = FontWeight.Bold, color = Color(0xFF15171C)) }
        Column { Txt("${T("Radar")} ${(v.meters / 10) * 10} ${T("m")}", size = 17.sp, w = FontWeight.SemiBold, color = if (bad) Color.White else C.ink, max = 1); Txt("${v.speed} ${T("km/soat")}", size = 14.sp, color = if (bad) Color.White else C.muted, max = 1) } } } }

/** Bitta xabar to'liq: ro'yxatdan yoki telefon bildirishnomasidan ochiladi */
@Composable fun NoticePage(nav: Nav, id: Long) {
    var x by remember(id) { mutableStateOf<JSONObject?>(null) }; var none by remember(id) { mutableStateOf(false) }; val scope = rememberCoroutineScope()
    LaunchedEffect(id) { scope.act { x = App.get("/me/notices").rows().find { it.l("id") == id }; none = x == null; App.post("/me/notices/seen", json("id" to id)); App.refresh() } }
    Page(T("Xabar"), nav::back) {
        x?.let { v -> Muted(whenAt(v.s("at"))); H(v.s("title"), size = 22.sp); if (v.s("text").isNotEmpty()) androidx.compose.foundation.text.selection.SelectionContainer { Txt(v.s("text"), size = 17.sp) }
            if (v.l("ride_id") > 0 && App.role == "client") Btn(T("Safarni ochish"), Modifier.fillMaxWidth()) { nav.go("ride/${v.l("ride_id")}") } }
        if (none) Muted(T("Xabar topilmadi"))
    }
}

@Composable fun Help(nav: Nav) { var l by remember { mutableStateOf(emptyList<JSONObject>()) }; var s by remember { mutableStateOf("") }; val scope = rememberCoroutineScope(); val phone = App.config?.s("phone").orEmpty()
    LaunchedEffect(Unit) { quiet { l = App.get("/tickets").rows() } }
    Page(T("Yordam"), nav::back) {
        if (phone.isNotEmpty()) Btn(phone, Modifier.fillMaxWidth(), "s", "phone") { openUri("tel:$phone") }
        H(T("Yangi murojaat"), size = 18.sp); Field(s, T("Savolingiz"), lines = 4) { s = it.take(1000) }; Btn(T("Yuborish"), Modifier.fillMaxWidth(), enabled = s.isNotBlank()) { scope.act { val r = App.post("/tickets", json("text" to s)) as JSONObject; s = ""; nav.go("chat/ticket/${r.l("id")}") } }
        if (l.isNotEmpty()) H(T("Murojaatlarim"), size = 18.sp); l.forEach { x -> Tile(Modifier.fillMaxWidth(), on = { nav.go("chat/ticket/${x.l("id")}") }) { Txt(x.s("subject"), max = 2); Muted(T(mapOf("new" to "Yangi", "answered" to "Javob bor", "closed" to "Yopilgan")[x.s("status")] ?: "")) } }
    }
}
