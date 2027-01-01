package uz.yogo.app

import android.content.ActivityNotFoundException
import android.content.Intent
import android.speech.RecognizerIntent
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import java.util.Date
import kotlinx.coroutines.async
import kotlinx.coroutines.awaitAll
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.delay
import org.json.JSONArray
import org.json.JSONObject
import uz.yogo.core.ApiException
import uz.yogo.core.TripService

/** Yig'ilayotgan buyurtma. Har o'zgarishda yangi nusxa yaratiladi va narx qayta so'raladi */
data class Order(
    val service: String = "taxi", val from: P? = null, val to: P? = null, val stops: List<P> = emptyList(), val options: Set<String> = emptySet(), val at: Date? = null, val size: String = "small", val hours: Int = 2, val promo: String = "",
) {
    fun json(rental: Long? = null): JSONObject = json("service" to service, "from" to from?.json(), "to" to (if (service == "rental") null else to?.json()), "stops" to stops.arr(), "options" to JSONArray(options), "at" to at?.let(::iso), "parcel_size" to size, "promo" to promo, "rental_id" to rental)
    val ready get() = from != null && (service == "rental" || to != null)
}
/** Narxga ta'sir qilmaydigan ma'lumotlar */
data class Extra(val comment: String = "", val change: Int = 0, val riderName: String = "", val riderPhone: String = "", val recName: String = "", val recPhone: String = "", val leaveDoor: Boolean = false, val bonus: Boolean = false)

/** Qayta buyurtma uchun navbatdagi buyurtma */
private var again: Order? = null

@Composable fun ClientScreens(nav: Nav) {
    val order = remember { mutableStateOf(Order()) }; val extra = remember { mutableStateOf(Extra()) }
    val p = nav.top.split("/")
    when {
        nav.top == "home" -> ClientHome(nav, order, extra)
        nav.top == "login" -> Login(nav::back) { nav.back() }
        !App.logged -> Login(nav::back) {}
        p[0] == "ride" -> RidePage(nav, p[1].toLong())
        p[0] == "rides" -> Rides(nav)
        p[0] == "wallet" -> Wallet(nav)
        p[0] == "me" -> Profile(nav)
        p[0] == "notices" -> Notices(nav)
        p[0] == "notice" -> NoticePage(nav, p[1].toLong())
        p[0] == "help" -> Help(nav)
        p[0] == "returns" -> Returns(nav)
        p[0] == "chat" -> ChatPage("${p[1]}/${p[2]}", nav::back)
    }
}

/** Pastki oyna: xarita ustida turadi */
@Composable fun Panel(m: Modifier = Modifier, footer: (@Composable ColumnScope.() -> Unit)? = null, header: (@Composable ColumnScope.() -> Unit)? = null, white: Boolean = false, content: @Composable ColumnScope.() -> Unit) = Surface(m.fillMaxWidth(), RoundedCornerShape(topStart = 22.dp, topEnd = 22.dp), if (white) C.card else C.page, C.ink, shadowElevation = 12.dp) {
    Column(Modifier.imePadding()) {
        header?.invoke(this)
        Column(Modifier.weight(1f, false).verticalScroll(rememberScrollState()).then(if (footer == null) Modifier.navigationBarsPadding() else Modifier).padding(vertical = if (white) 12.dp else 0.dp, horizontal = if (white) 14.dp else 0.dp), Arrangement.spacedBy(8.dp), content = content)
        if (footer != null) Column(Modifier.padding(top = 8.dp).background(C.card, RoundedCornerShape(topStart = 20.dp, topEnd = 20.dp)).navigationBarsPadding().padding(horizontal = 14.dp, vertical = 12.dp), Arrangement.spacedBy(10.dp), content = footer)
    }
}

@Composable private fun ClientHome(nav: Nav, order: MutableState<Order>, extra: MutableState<Extra>) {
    var o by order; var x by extra; val scope = rememberCoroutineScope(); val simple = App.me?.b("simple_mode") == true
    var search by remember { mutableStateOf<String?>(null) }; var back2 by remember { mutableStateOf(false) }; var onMap by remember { mutableStateOf<String?>(null) }; var menu by remember { mutableStateOf(false) }; var more by remember { mutableStateOf(false) }; var time by remember { mutableStateOf(false) }; var details by remember { mutableStateOf(false) }
    var q by remember { mutableStateOf<JSONObject?>(null) }; var err by remember { mutableStateOf("") }; var cls by remember { mutableLongStateOf(0) }; var wish by remember { mutableStateOf("") }; var pay by remember { mutableStateOf("cash") }; var busy by remember { mutableStateOf(false) }
    var cars by remember { mutableStateOf(emptyList<JSONObject>()) }; var active by remember { mutableStateOf(emptyList<JSONObject>()) }; var payOpen by remember { mutableStateOf(false) }; var near by remember { mutableStateOf(emptyList<P>()) }; var saved by remember { mutableStateOf(emptyList<JSONObject>()) }
    LaunchedEffect(App.logged) { quiet { near = App.get("/places/suggest?q=" + (o.from?.let { "&lat=${it.lat}&lng=${it.lng}" } ?: "")).rows().take(4).map { P(it.s("title"), it.optDouble("lat"), it.optDouble("lng")) }; if (App.logged) saved = App.get("/me/places").rows() } }
    LaunchedEffect(Unit) { again?.let { o = it; again = null }; if (o.from == null) hereIfAllowed { la, ln -> scope.act { val p = reverse(la, ln); if (o.from == null) o = o.copy(from = p) } } }
    LaunchedEffect(App.logged) { if (App.logged) while (true) { quiet { active = App.get("/rides/active").rows() }; delay(15000) } else active = emptyList() }
    LaunchedEffect(o, App.logged) { q = null; err = ""; if (!o.ready) return@LaunchedEffect; delay(150)
        try { val r = quote(o); q = r; val l = r.list("classes"); if (l.none { it.l("class_id") == cls }) cls = (l.firstOrNull { it.s("code") == wish } ?: l.first()).l("class_id") } catch (e: ApiException) { err = e.message ?: "" } }
    /** Eng yaqin bo'sh mashina necha daqiqada keladi (taxminan); mashina bo'lmasa null */
    fun eta(code: String? = null): Int? = o.from?.let { a -> cars.filter { !it.isNull("lat") && if (o.service == "delivery") it.s("kind") == "courier" else it.s("kind") != "courier" && (code == null || it.s("code") == code) }.minOfOrNull { mins(a, P("", it.optDouble("lat"), it.optDouble("lng"))) } }
    fun set(k: String, p: P) { o = when { k == "from" -> o.copy(from = p); k == "to" -> o.copy(to = p); k == "add" -> o.copy(stops = o.stops + p); else -> o.copy(stops = o.stops.mapIndexed { i, s -> if (i == k.toInt()) p else s }) } }
    search?.let { k -> BackHandler { search = null; back2 = false }; return PlaceSearch(T(when (k) { "from" -> "Qayerdan"; "to" -> "Qayerga"; else -> "To‘xtash joyi" }), o.from, { search = null }, { onMap = k; search = null }, if (k == "to") o.from else null, { back2 = true; search = "from" }) { set(k, it); search = if (k == "from" && o.to == null && back2) "to" else null; back2 = false } }
    if (onMap != null) BackHandler { onMap = null }
    val rent = o.service == "rental"; val sel = q?.list("classes")?.let { l -> l.firstOrNull { it.l("class_id") == cls } ?: l.first() }
    Column(Modifier.fillMaxSize()) {
        Box(Modifier.weight(1f)) {
            val near1 = eta(); val home = q == null; val bub = { m: Int? -> T("Shu yerdan olib ketamiz") + if (m != null) " • $m ${T("daqiqa")}" else "" }
            val pins = cars.mapNotNull { carPin(it) } + o.stops.map { Pin(it.lat, it.lng, "a") } + listOfNotNull(
                o.to?.takeIf { !rent }?.let { Pin(it.lat, it.lng, "b", label = q?.let { z -> T("{n} da yetib borasiz").replace("{n}", hm2(z.i("min") + (near1 ?: 0), o.at)) } ?: it.title) },
                o.from?.let { if (home) Pin(it.lat, it.lng, "here", label = it.title, sub = bub(near1)) else if (near1 != null && o.at == null) Pin(it.lat, it.lng, "a", label = "$near1 ${T("daqiqa")}", sub = T("Yetib keladi")) else Pin(it.lat, it.lng, "a", label = it.title) })
            OsmMap(Modifier.fillMaxSize(), pins, q?.line("line").orEmpty(), fit = listOf(o.from, o.to, q?.s("quote_id")).takeIf { o.from != null || o.to != null },
                onPin = { p -> if (p.kind == "here" || p.kind == "a") search = "from" else if (p.kind == "b") search = "to" },
                onTap = { la, ln -> val k = onMap ?: if (o.from == null) "from" else if (o.to == null && !rent) "to" else null; if (k != null) { onMap = null; scope.act { set(k, reverse(la, ln)) } } },
                onCenter = { la, ln -> scope.act { quiet { cars = App.get("/cars?lat=$la&lng=$ln").rows() } } })
            Row(Modifier.fillMaxWidth().statusBarsPadding().padding(14.dp), Arrangement.SpaceBetween, Alignment.CenterVertically) {
                if (q == null) IcoBtn("menu", T("Menyu"), dot = (App.me?.i("unread") ?: 0) > 0) { menu = true } else Spacer(Modifier.size(48.dp))
                if (onMap != null) Txt(T("Xaritadan tanlash"), Modifier.background(C.navy, RoundedCornerShape(12.dp)).padding(horizontal = 16.dp, vertical = 12.dp), color = Color.White)
                if (App.logged && App.on("cashback") && q == null) Column(Modifier.clip(RoundedCornerShape(12.dp)).background(C.chip).clickable { nav.go("wallet") }.padding(horizontal = 11.dp, vertical = 6.dp), Arrangement.spacedBy(2.dp), Alignment.CenterHorizontally) { Row(verticalAlignment = Alignment.CenterVertically) { Txt("${App.me!!.l("bonus")}", w = FontWeight.SemiBold, color = Color.White); Spacer(Modifier.width(5.dp)); Box(Modifier.size(20.dp).background(Color.White, CircleShape), Alignment.Center) { Txt("Y", size = 13.sp, w = FontWeight.Bold, color = C.blue) } }; Txt(T("Bonuslar"), size = 12.sp, color = Color.White) }
            }
            if (q != null) IcoBtn("back", T("Orqaga"), Modifier.align(Alignment.BottomStart).padding(14.dp)) { o = o.copy(to = null, stops = emptyList(), service = "taxi") }
            val here = rememberHere(); IcoBtn("gps", T("Mening joyim"), Modifier.align(Alignment.BottomEnd).padding(14.dp)) { here { la, ln -> scope.act { set("from", reverse(la, ln)) } } }
        }
        if (onMap == null) Panel(Modifier.heightIn(max = if (q == null) 380.dp else 500.dp), white = o.to == null && !rent, footer = if (sel == null) null else ({ Row(horizontalArrangement = Arrangement.spacedBy(14.dp), verticalAlignment = Alignment.CenterVertically) {
            Bare(if (pay == "cash") "money" else "purse", T(PAY.getValue(pay)), if (pay == "cash") Color(0xFF35B46A) else C.blue) { payOpen = true }
            Btn(T("Buyurtma berish"), Modifier.weight(1f).heightIn(min = 56.dp), enabled = !busy) { if (!App.logged) nav.go("login") else { busy = true; val c = sel; val it = q!!; scope.act({ busy = false }) {
                    val b = o.json(rentalOf(o, c)).put("quote_id", c.s("quote_id").ifEmpty { it.s("quote_id") }).put("class_id", c.l("class_id")).put("pay", pay).put("comment", x.comment).put("rider_name", x.riderName).put("rider_phone", x.riderPhone).put("receiver_name", x.recName).put("receiver_phone", x.recPhone).put("leave_door", x.leaveDoor).put("use_bonus", x.bonus).put("source", "app")
                    if (x.change > 0 && pay == "cash") b.put("change_from", x.change); val ride = App.post("/rides", b) as JSONObject; o = Order(from = o.from); x = Extra(); nav.go("ride/${ride.l("id")}") } } }
            if (!simple) Bare("gear", T("Qo‘shimcha"), n = o.options.size + listOf(x.comment, o.promo, x.riderPhone).count { s -> s.isNotEmpty() }) { more = true }
        } })) {
            active.firstOrNull()?.let { r -> Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(C.hero).clickable { nav.go("ride/${r.l("id")}") }.padding(14.dp), verticalAlignment = Alignment.CenterVertically) { Txt(r.point("to")?.title ?: r.point("from")!!.title, Modifier.weight(1f), w = FontWeight.SemiBold, color = Color.White, max = 1); statusTag(r.s("status")) } }
            val svc = listOf("delivery" to "Yetkazish", "intercity" to "Shaharlararo", "rental" to "Ijara").filter { App.on(it.first) }
            if (o.service != "taxi" && q == null) Row(Modifier.fillMaxWidth().padding(horizontal = if (rent || o.to != null) 14.dp else 0.dp), verticalAlignment = Alignment.CenterVertically) { H(T(svc.firstOrNull { it.first == o.service }?.second ?: "Taksi"), Modifier.weight(1f), 19.sp); IcoBtn("x", T("Taksi"), bg = C.soft) { o = o.copy(service = "taxi"); cls = 0 } }
            val top = Modifier.clip(RoundedCornerShape(20.dp))
            if (o.to == null && !rent) { WhereTo { search = "to" }; if (o.from == null) Column(top.background(C.soft)) { AddrRow(null, T("Qayerdan"), false) { search = "from" } } }
            else Card(pad = 0.dp, gap = 0.dp) {
                AddrRow(o.from?.title, T("Qayerdan"), false, { if (!simple && o.from != null) Soft(T("Izoh")) { more = true } }) { search = "from" }
                o.stops.forEachIndexed { i, x -> Div(); AddrRow(x.title, "", false, { SoftIco("x", T("O‘chirish")) { o = o.copy(stops = o.stops.filterIndexed { j, _ -> j != i }) } }) { search = "$i" } }
                if (o.to != null && !rent) { Div(); AddrRow(o.to?.title, T("Qayerga"), true, { val t = o.to!!; if (!simple) { val kept = saved.any { it.s("title") == t.title }
                    SoftIco(if (kept) "check" else "star", T("Manzilni saqlash")) { if (!App.logged) nav.go("login") else if (!kept) scope.act { App.post("/me/places", t.json().put("kind", "other")); saved = App.get("/me/places").rows(); App.toast = T("Saqlandi") } }
                    if (o.stops.size < 4 && o.service != "intercity") { Spacer(Modifier.width(6.dp)); SoftIco("plus", T("To‘xtash joyi")) { search = "add" } } } }, q?.let { "~${it.i("min")} ${T("daqiqa")}" }.orEmpty()) { search = "to" } }
            }
            if (rent) Chips { App.config!!.list("rentals").distinctBy { it.i("hours") }.forEach { r -> Chip("${r.i("hours")} ${T("soat")}, ${r.i("km")} ${T("km")}", o.hours == r.i("hours")) { o = o.copy(hours = r.i("hours")) } } }
            if (o.service == "delivery") Card { Segment(listOf("small" to "Kichik", "medium" to "O‘rta", "big" to "Katta"), o.size) { o = o.copy(size = it) }
                if (o.ready) { Field(x.recName, T("Qabul qiluvchi")) { x = x.copy(recName = it.take(80)) }; Field(x.recPhone, T("Telefoni"), type = KeyboardType.Phone) { x = x.copy(recPhone = it) }; if (App.on("leave_door")) Toggle(T("Eshik oldiga qoldirish"), x.leaveDoor) { x = x.copy(leaveDoor = it) } } }
            if (err.isNotEmpty()) Card { Txt(err, color = C.red) }
            if (o.ready && q == null && err.isEmpty()) LinearProgressIndicator(Modifier.fillMaxWidth(), C.blue, C.line)
            if (o.to == null && !rent) { if (!simple) Chips { listOf("home" to "Uy", "work" to "Ish").forEach { (k, n) -> val p = saved.firstOrNull { it.s("kind") == k }; Chip((if (p == null) "+  " else "") + T(n)) { if (p != null) set("to", P(p.s("title"), p.optDouble("lat"), p.optDouble("lng"))) else nav.go("me") } }; Chip("+  " + T("Boshqa manzil")) { search = "to" } }
                (saved.filter { it.s("kind") == "other" }.map { P(it.s("title"), it.optDouble("lat"), it.optDouble("lng")) } + near).distinctBy { it.title }.take(5).forEach { p -> Row(Modifier.fillMaxWidth().clickable { set("to", p) }.padding(vertical = 7.dp, horizontal = 4.dp), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) { Ico("spot", 24.dp, if (C.dark) C.muted else Color(0xFFC9CCD2)); Txt(p.title, Modifier.weight(1f), 16.sp, max = 1); o.from?.let { a -> Muted("~${mins(a, p)} ${T("daqiqa")}", size = 14.sp) } } }
                if (App.on("phrase") && !simple) Phrase { r -> wish = r.s("class"); if (wish.isNotEmpty()) cls = 0
                    o = o.copy(from = r.point("from") ?: o.from, to = r.point("to") ?: o.to, at = r.s("at").takeIf { it.isNotEmpty() }?.let(::parseTime), options = r.optJSONArray("options")?.let { a -> (0 until a.length()).map(a::getString).toSet() } ?: emptySet()) }
                if (!simple && o.service == "taxi" && svc.isNotEmpty()) Chips { svc.forEach { (k, n) -> Chip(T(n)) { o = o.copy(service = k, stops = emptyList()); cls = 0 } } } }
            if (sel != null) { val z = q!!; if (App.on("scheduled") && !simple) Chips(Modifier.padding(horizontal = 10.dp)) { Chip(T("Hozir"), o.at == null) { o = o.copy(at = null) }; Chip(o.at?.let(::local) ?: T("Vaqtni tanlash"), o.at != null) { time = true } }
                Card(pad = 10.dp) { Chips { (if (simple) listOf(sel) else z.list("classes")).forEach { k -> ClassCard(if (k.s("kind") == "courier") o.size else k.s("code"), App.name(k.o("name")!!), som(k.l("total")), if (k.l("discount") > 0) k.l("price") else 0, k === sel, if (o.at == null && !rent) eta(k.s("code").takeIf { o.service != "delivery" }) else null, z.optDouble("surge", 1.0)) { cls = k.l("class_id") } } }
                    if (!simple) { Row(Modifier.fillMaxWidth().heightIn(min = 44.dp).clickable { details = !details }.padding(horizontal = 8.dp), verticalAlignment = Alignment.CenterVertically) { Muted((if (sel.s("kind") == "courier") T("Narx") else "${sel.i("seats")} ${T("kishi")}") + if (z.b("exact") || rent) "" else " · " + T("Yo‘l bo‘ylab taxminiy masofa"), Modifier.weight(1f)); Txt(if (details) "−" else "+", size = 20.sp, color = C.muted) }
                        if (details) Column(Modifier.padding(horizontal = 8.dp)) { val a = sel.optJSONArray("lines"); for (i in 0 until (a?.length() ?: 0)) { val v = a!!.getJSONArray(i); KV(lineName(v.getString(0)), som(v.getLong(1))) }; if (sel.l("discount") > 0) KV(T("Chegirma"), "−" + som(sel.l("discount"))) } } } }
        }
    }
    if (payOpen) Sheet(T("To‘lov usuli"), { payOpen = false }) { val m = App.me?.l("money") ?: 0
        MenuRow("money", T("Naqd"), if (pay == "cash") "✓" else "") { pay = "cash"; payOpen = false }
        if (App.logged) MenuRow("purse", T("Hamyon"), som(m) + if (pay == "wallet") " ✓" else "") { if (m >= (sel?.l("total") ?: 0)) { pay = "wallet"; payOpen = false } else App.toast = T("Hisob") + ": " + som(m) }
        if (App.logged && App.on("companies")) MenuRow("box", T("Kompaniya"), if (pay == "company") "✓" else "") { pay = "company"; payOpen = false } }
    if (menu) Menu(nav) { menu = false }
    if (more) MoreSheet(o, x, { more = false }) { a, b -> o = a; x = b; more = false }
    if (time) WhenPicker({ time = false }) { o = o.copy(at = it) }
}

private fun rentalOf(o: Order, c: JSONObject): Long? = if (o.service != "rental") null else App.config!!.list("rentals").firstOrNull { it.i("hours") == o.hours && it.l("class_id") == c.l("class_id") }?.l("id")
/** Ijarada har klassning o'z paketi bor: narxlari birga so'raladi */
private suspend fun quote(o: Order): JSONObject {
    if (o.service != "rental") return App.post("/quote", o.json()) as JSONObject
    val all = coroutineScope { App.config!!.list("rentals").filter { it.i("hours") == o.hours }.map { async { App.post("/quote", o.json(it.l("id"))) as JSONObject } }.awaitAll() }
    return all.first().put("classes", JSONArray(all.map { r -> r.list("classes").first().put("quote_id", r.s("quote_id")) }))
}
private fun parseTime(s: String): Date? = runCatching { Date.from(java.time.OffsetDateTime.parse(s).toInstant()) }.getOrNull() ?: runCatching { Date.from(java.time.LocalDateTime.parse(s.replace(' ', 'T')).toInstant(java.time.ZoneOffset.UTC)) }.getOrNull()
private fun lineName(k: String): String = if (k.startsWith("opt:")) App.config!!.list("options").firstOrNull { it.s("code") == k.drop(4) }?.let(App::name) ?: k else T(LINES[k] ?: k)

/** To'g'ri chiziq bo'yicha taxminiy yo'l vaqti: yo'l 1.3 barobar uzun, shaharda 26 km/soat */
fun mins(a: P, b: P): Int { val y = (a.lat - b.lat) * 111.2; val x = (a.lng - b.lng) * 111.2 * Math.cos(Math.toRadians(a.lat)); return Math.ceil(Math.hypot(x, y) * 1.3 / 26 * 60).toInt().coerceAtLeast(1) }
private fun hm2(min: Int, at: Date?): String = local(Date((at?.time ?: System.currentTimeMillis()) + min * 60000L)).takeLast(5)
@Composable private fun Div() = HorizontalDivider(Modifier.padding(start = 52.dp, end = 14.dp), color = C.line)
@Composable private fun Soft(s: String, on: () -> Unit) = Box(Modifier.height(38.dp).clip(RoundedCornerShape(10.dp)).background(C.soft).clickable(role = Role.Button, onClick = on).padding(horizontal = 12.dp), Alignment.Center) { Txt(s, size = 14.sp) }
@Composable private fun SoftIco(n: String, label: String, on: () -> Unit) = Box(Modifier.size(38.dp).clip(RoundedCornerShape(10.dp)).background(C.soft).clickable(role = Role.Button, onClick = on).semantics { contentDescription = label }, Alignment.Center) { Ico(n, 18.dp) }
@Composable private fun AddrRow(v: String?, hint: String, end: Boolean, tail: @Composable () -> Unit = {}, sub: String = "", on: () -> Unit) = Row(Modifier.fillMaxWidth().heightIn(min = 60.dp).clickable(onClick = on).padding(horizontal = 14.dp), verticalAlignment = Alignment.CenterVertically) {
    Dot(end); Spacer(Modifier.width(18.dp)); Txt(v ?: hint, Modifier.weight(1f, false), 16.sp, color = if (v == null) C.muted else C.ink, max = 1); if (sub.isNotEmpty()) Txt(" $sub", size = 15.sp, color = C.muted, max = 1); Spacer(Modifier.width(8.dp)); if (sub.isEmpty()) Spacer(Modifier.weight(.01f)); tail()
}
@Composable private fun ClassCard(code: String, name: String, price: String, old: Long, sel: Boolean, eta: Int?, surge: Double, on: () -> Unit) = Surface(on, Modifier.width(150.dp), shape = RoundedCornerShape(16.dp), color = if (sel) C.soft else Color.Transparent, contentColor = C.ink) {
    Box { Column(Modifier.padding(horizontal = 12.dp, vertical = 10.dp)) {
        Box { Car(code, Modifier.width(112.dp).height(56.dp).alpha(if (sel) 1f else .6f)); if (eta != null) Txt("$eta ${T("daq")}", Modifier.align(Alignment.BottomStart).background(C.card, RoundedCornerShape(6.dp)).padding(horizontal = 6.dp, vertical = 1.dp), 12.sp, color = if (sel) C.ink else C.muted) }
        Row(Modifier.padding(top = 6.dp), Arrangement.spacedBy(5.dp), Alignment.CenterVertically) { Txt(price, size = 17.sp, w = FontWeight.Medium, max = 1); if (old > 0) Text(som(old).substringBeforeLast('\u00a0'), color = C.muted, fontSize = 13.sp, maxLines = 1, textDecoration = TextDecoration.LineThrough) }; Txt(name, size = 14.sp, color = if (sel) C.ink else C.muted, max = 1) }
        if (surge > 1) Box(Modifier.align(Alignment.TopEnd).padding(6.dp)) { Bolt(surge) } }
}
/** Bosh sahifadagi katta qidiruv tugmasi: chapda yarim ko'ringan mashina, o'ngda ko'k doira */
@Composable private fun WhereTo(on: () -> Unit) = Surface(on, Modifier.fillMaxWidth(), shape = RoundedCornerShape(18.dp), color = C.card, contentColor = C.ink, border = BorderStroke(1.5.dp, Brush.horizontalGradient(listOf(Color(0xFFC9B8F5), Color(0xFFB9E3F7)))), shadowElevation = 5.dp) { Box(Modifier.height(66.dp)) {
    Box(Modifier.fillMaxWidth(.74f).fillMaxHeight().background(if (C.dark) C.softOn else Color(0xFFEAEFFD), RoundedCornerShape(topEnd = 33.dp, bottomEnd = 33.dp)))
    Car("comfort", Modifier.align(Alignment.CenterStart).offset(x = (-44).dp, y = 3.dp).requiredSize(104.dp, 58.dp))
    Row(Modifier.fillMaxSize().padding(start = 72.dp, end = 14.dp), verticalAlignment = Alignment.CenterVertically) { Txt(T("Qayerga boramiz?"), Modifier.weight(1f), 19.sp, FontWeight.Medium); Box(Modifier.size(38.dp).background(C.blue, CircleShape), Alignment.Center) { Ico("next", 20.dp, Color.White) } } } }
private val PAY = mapOf("cash" to "Naqd", "wallet" to "Hamyon", "company" to "Kompaniya")
/** Qutisiz belgi: to'lov usuli va qo'shimchalar */
@Composable private fun Bare(icon: String, s: String, tint: Color = C.ink, n: Int = 0, on: () -> Unit) = Box(Modifier.size(48.dp).clip(CircleShape).clickable(role = Role.Button, onClick = on).semantics { contentDescription = s }, Alignment.Center) { Ico(icon, 30.dp, tint); if (n > 0) Box(Modifier.align(Alignment.TopEnd).size(18.dp).background(C.blue, CircleShape), Alignment.Center) { Txt("$n", size = 11.sp, color = Color.White) } }

/** Buyurtmani bir jumlada yozish yoki aytish */
@Composable private fun Phrase(done: (JSONObject) -> Unit) {
    var s by remember { mutableStateOf("") }; val scope = rememberCoroutineScope()
    fun go(v: String) { if (v.isNotBlank()) scope.act { val r = App.post("/phrase", json("text" to v)) as JSONObject; s = ""; done(r) } }
    val mic = rememberLauncherForActivityResult(ActivityResultContracts.StartActivityForResult()) { r -> r.data?.getStringArrayListExtra(RecognizerIntent.EXTRA_RESULTS)?.firstOrNull()?.let { s = it; go(it) } }
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        Field(s, T("Masalan: ertaga 8 da Chorsudan aeroportga"), Modifier.weight(1f)) { s = it.take(300) }
        if (s.isBlank()) IcoBtn("mic", T("Ovoz bilan"), bg = C.soft) { try { mic.launch(Intent(RecognizerIntent.ACTION_RECOGNIZE_SPEECH).putExtra(RecognizerIntent.EXTRA_LANGUAGE_MODEL, RecognizerIntent.LANGUAGE_MODEL_FREE_FORM).putExtra(RecognizerIntent.EXTRA_LANGUAGE, mapOf("uz" to "uz-UZ", "ru" to "ru-RU", "en" to "en-US")[App.lang])) } catch (_: ActivityNotFoundException) { App.toast = T("Bu telefonda ovoz bilan yozish yo‘q") } }
        else IcoBtn("check", T("Yuborish"), bg = C.blue, tint = Color.White) { go(s) }
    }
}

@Composable private fun MoreSheet(o0: Order, x0: Extra, close: () -> Unit, save: (Order, Extra) -> Unit) {
    var o by remember { mutableStateOf(o0) }; var x by remember { mutableStateOf(x0) }; var people by remember { mutableStateOf(emptyList<JSONObject>()) }
    LaunchedEffect(Unit) { if (App.logged) quiet { people = App.get("/me/people").rows() } }
    Sheet(T("Qo‘shimcha"), close) {
        App.config!!.list("options").forEach { p -> val k = p.s("code"); Toggle(App.name(p), k in o.options, "+" + som(p.l("price"))) { o = o.copy(options = if (it) o.options + k else o.options - k) } }
        Field(x.comment, T("Izoh")) { x = x.copy(comment = it.take(400)) }
        if (App.on("promos")) Field(o.promo, T("Promokod")) { o = o.copy(promo = it.trim().take(20)) }
        if (App.on("change")) { Muted(T("Qaytim kerak")); Chips { listOf(0, 50000, 100000, 200000).forEach { n -> Chip(if (n == 0) "—" else som(n), x.change == n) { x = x.copy(change = n) } } } }
        if (o.service != "delivery") { Muted(T("Kim yuradi")); Chips { Chip(T("O‘zim"), x.riderPhone.isEmpty()) { x = x.copy(riderName = "", riderPhone = "") }; people.forEach { p -> Chip(p.s("name"), x.riderPhone == p.s("phone")) { x = x.copy(riderName = p.s("name"), riderPhone = p.s("phone")) } } }
            Field(x.riderName, T("Boshqa odam")) { x = x.copy(riderName = it.take(80)) }; Field(x.riderPhone, T("Telefoni"), type = KeyboardType.Phone) { x = x.copy(riderPhone = it) } }
        if (App.on("cashback") && (App.me?.l("bonus") ?: 0) > 0) Toggle(T("Bonus bilan to‘lash"), x.bonus, som(App.me!!.l("bonus"))) { x = x.copy(bonus = it) }
        Btn(T("Saqlash"), Modifier.fillMaxWidth()) { save(o, x) }
    }
}

@Composable private fun Menu(nav: Nav, close: () -> Unit) = Sheet(App.me?.s("name")?.ifEmpty { App.me!!.s("phone") } ?: "Yogo", close) {
    val go = { s: String -> close(); nav.go(s) }; val dark = C.dark
    if (!App.logged) Btn(T("Kirish"), Modifier.fillMaxWidth(), icon = "user") { go("login") } else {
        MenuRow("list", T("Safarlar")) { go("rides") }; MenuRow("purse", T("Hamyon"), som(App.me!!.l("money"))) { go("wallet") }; MenuRow("bell", T("Bildirishnomalar"), App.me!!.i("unread").takeIf { it > 0 }?.toString() ?: "") { go("notices") }; MenuRow("user", T("Profil")) { go("me") } }
    if (App.on("returns")) MenuRow("swap", T("Qaytish reyslari")) { go("returns") }
    if (App.logged) MenuRow("chat", T("Yordam")) { go("help") }
    Row(Modifier.fillMaxWidth(), Arrangement.SpaceBetween, Alignment.CenterVertically) { Langs(); IcoBtn("moon", T("Tungi ko‘rinish"), bg = C.soft) { App.setDarkMode(!dark) } }
}
@Composable fun MenuRow(icon: String, s: String, v: String = "", on: () -> Unit) = Row(Modifier.fillMaxWidth().heightIn(min = 52.dp).clickable(onClick = on), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) { Ico(icon, tint = C.blue); Txt(s, Modifier.weight(1f), 16.sp, FontWeight.Medium); if (v.isNotEmpty()) Muted(v, size = 14.sp) }

/** Bitta safar: holat, haydovchi, kuzatish, baho */
@Composable private fun RidePage(nav: Nav, id: Long) {
    var r by remember { mutableStateOf<JSONObject?>(null) }; var car by remember { mutableStateOf<Pin?>(null) }; var line by remember { mutableStateOf(emptyList<P>()) }; val scope = rememberCoroutineScope()
    var stars by remember { mutableIntStateOf(0) }; var why by remember { mutableStateOf(emptySet<String>()) }; var cancel by remember { mutableStateOf(false) }; var sos by remember { mutableStateOf(false) }
    suspend fun load() { val v = App.obj("/rides/$id"); r = v; car = v.o("driver")?.let { d -> carPin(d, v.o("class")!!.s("code")) } }
    LaunchedEffect(id) { scope.act { load() }; while (true) { delay(7000); if (r?.s("status") !in listOf("done", "cancelled", "no_car")) quiet { load() } } }
    LaunchedEffect(id) { App.events.collect { (e, x) -> val v = r; if (e == "ride") quiet { load() } else if (e == "message") App.toast = T("Xabar") + ": " + x.s("text") else if (e == "car" && v?.o("driver")?.l("id") == x.l("id")) car = carPin(x.put("transport", v!!.o("driver")!!.s("transport")), v.o("class")!!.s("code")) } }
    val v = r ?: return Box(Modifier.fillMaxSize(), Alignment.Center) { CircularProgressIndicator(color = C.blue) }
    val a = v.point("from")!!; val b = v.point("to"); val st = v.s("status"); val d = v.o("driver"); val live = st in listOf("accepted", "arrived", "started"); val can = st in listOf("scheduled", "searching", "accepted", "arrived")
    LaunchedEffect(live || st == "searching") { if (live || st == "searching") TripService.start(App.ctx, id) else TripService.stop(App.ctx) }
    LaunchedEffect(id) { if (b != null) quiet { line = App.obj("/route?a=${a.lat},${a.lng}&b=${b.lat},${b.lng}").line("line") } }
    Column(Modifier.fillMaxSize()) {
        Box(Modifier.weight(1f)) { OsmMap(Modifier.fillMaxSize(), listOfNotNull(Pin(a.lat, a.lng, "a"), b?.let { Pin(it.lat, it.lng, "b", label = "${v.i("minutes")} ${T("daqiqa")}", sub = "${km1(v.optDouble("km"))} ${T("km")}") }, car.takeIf { live }), line, fit = line.size to id); IcoBtn("back", T("Orqaga"), Modifier.statusBarsPadding().padding(14.dp)) { nav.home() } }
        val left = if (st == "accepted") minsTo(v.s("promise_at")) else null
        val title = if (st == "searching") T("Mashina qidiryapmiz") else if (left != null) T("{n} daqiqada yetib keladi").replace("{n}", "$left") else T(mapOf("scheduled" to "Rejalashtirilgan", "accepted" to "Yo‘lda", "arrived" to "Yetib keldi", "started" to "Safarda", "done" to "Yakunlandi", "cancelled" to "Bekor qilingan")[st] ?: "Mashina topilmadi")
        Surface(Modifier.fillMaxWidth().heightIn(max = 600.dp), RoundedCornerShape(topStart = 20.dp, topEnd = 20.dp), Color.Transparent, C.ink, shadowElevation = 12.dp) { Column(if (st == "cancelled" || st == "no_car") Modifier.background(C.navy) else if (st == "arrived") Modifier.background(C.go) else Modifier.background(C.ride)) {
            Row(Modifier.fillMaxWidth().padding(start = 20.dp, end = 20.dp, top = 18.dp, bottom = 16.dp), verticalAlignment = Alignment.CenterVertically) { H(title, Modifier.weight(1f), 21.sp, Color.White); if (st == "scheduled") Txt(whenAt(v.s("at")), color = Color.White) }
            Column(Modifier.clip(RoundedCornerShape(topStart = 20.dp, topEnd = 20.dp)).background(C.page).verticalScroll(rememberScrollState()).navigationBarsPadding(), Arrangement.spacedBy(8.dp)) {
            if (st == "searching") LinearProgressIndicator(Modifier.fillMaxWidth(), C.blue, C.line)
            if (d != null) Card(pad = 10.dp) {
                Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(C.soft).padding(14.dp), Arrangement.spacedBy(14.dp)) {
                    Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f).padding(end = 8.dp)) { if (d.s("color").isNotEmpty()) Txt(d.s("color"), size = 16.sp, max = 1); Txt(d.s("car").ifEmpty { App.name(v.o("class")!!) }, size = 16.sp, max = 2) }; if (d.s("plate").isNotEmpty()) Plate(d.s("plate")) else Car(d.s("transport"), Modifier.size(84.dp, 48.dp)) }
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Box(contentAlignment = Alignment.BottomCenter) { Box(Modifier.padding(bottom = 7.dp).size(48.dp).background(C.blue, CircleShape), Alignment.Center) { Txt(d.s("name").take(1).ifEmpty { "?" }, size = 19.sp, color = Color.White, w = FontWeight.SemiBold) }; if (d.s("rating").isNotEmpty()) Row(Modifier.background(C.card, RoundedCornerShape(8.dp)).padding(horizontal = 6.dp, vertical = 1.dp), verticalAlignment = Alignment.CenterVertically) { Txt("★", size = 11.sp, color = Color(0xFFF5B301)); Txt(d.s("rating"), size = 12.sp) } }
                        Txt(d.s("name"), Modifier.weight(1f).padding(horizontal = 12.dp), 17.sp, max = 1)
                        if (live && App.on("chat")) IcoBtn("talk", T("Yozish")) { nav.go("chat/ride/$id") }; if (live) { Spacer(Modifier.width(10.dp)); IcoBtn("call", T("Qo‘ng‘iroq")) { openUri("tel:${d.s("phone")}") } } }
                }
                if (live) Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) { if (App.on("share")) Btn(T("Ulashish"), Modifier.weight(1f), "s", "send") { share(v.s("share_url")) }; if (App.on("sos")) Btn("SOS", if (App.on("share")) Modifier else Modifier.weight(1f), "d", "guard") { sos = true } }
            }
            if (v.s("pin").isNotEmpty() && st in listOf("accepted", "arrived")) CodeTile(T("Safar kodi"), v.s("pin")); if (v.s("receiver_code").isNotEmpty() && (can || live)) CodeTile(T("Qabul qiluvchi kodi"), v.s("receiver_code"))
            Card { Way(a.title, v.optJSONArray("stops").objects().map { it.s("title") }, b?.title) }
            Card(gap = 4.dp) { Line2(if (v.s("pay") == "cash") "money" else "purse", T(PAY[v.s("pay")] ?: ""), App.name(v.o("class")!!) + if (v.l("discount") > 0) " · −${som(v.l("discount"))}" else "", som(v.l("total"))); if (live) Line2("plus", T("Yana buyurtma"), T("Yaqinlaringiz uchun")) { nav.home() }; if (!can) KV(T("Buyurtma"), "№$id") }
            if (st == "searching" && App.on("raise")) Card { Muted(T("Narxni oshirish")); Chips { listOf(2000, 5000, 10000).forEach { n -> Chip("+" + som(n)) { scope.act { App.post("/rides/$id/raise", json("sum" to n)); load() } } } } }
            if (st == "done" && !v.b("rated")) Card { H(T("Safar qanday o‘tdi?"), size = 19.sp); Row { (1..5).forEach { i -> Txt("★", Modifier.clip(CircleShape).clickable { stars = i }.semantics { contentDescription = "$i" }.padding(horizontal = 6.dp), 38.sp, color = if (i <= stars) Color(0xFFE5A900) else C.line) } }
                if (stars in 1..3) FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) { listOf("late" to "Kechikdi", "dirty" to "Toza emas", "rude" to "Qo‘pol", "driving" to "Haydash", "route" to "Yo‘l", "traffic" to "Tirbandlik", "price" to "Narx", "app" to "Ilova", "weather" to "Ob-havo").forEach { (k, n) -> Chip(T(n), k in why) { why = if (k in why) why - k else why + k } } }
                if (stars > 0) Btn(T("Yuborish"), Modifier.fillMaxWidth()) { scope.act { App.post("/rides/$id/rating", json("stars" to stars, "reasons" to JSONArray(why))); load() } } }
            val money = App.me?.l("money") ?: 0; if (st == "done" && App.on("tips") && v.l("tip") == 0L && money >= 5000) Card { Muted(T("Choychaqa")); Chips { listOf(5000, 10000, 20000).filter { it <= money }.forEach { n -> Chip(som(n)) { scope.act { App.post("/rides/$id/tip", json("sum" to n)); load(); App.refresh() } } } } }
            if (can) Card { Line2("cog", T("Buyurtmani bekor qilish"), "№$id") { cancel = true } }
            if (st in listOf("done", "cancelled", "no_car") && b != null && v.s("service") == "taxi") Card { Btn(T("Qayta buyurtma"), Modifier.fillMaxWidth(), "s") { again = Order(from = a, to = b, stops = v.optJSONArray("stops").objects().map { P(it.s("title"), it.optDouble("lat"), it.optDouble("lng")) }); nav.home() } }
            }
        } }
    }
    if (cancel) Ask(T("Bekor qilishni tasdiqlaysizmi?"), T("Bekor qilish"), { cancel = false }, true) { scope.act { App.post("/rides/$id/cancel"); load() } }
    if (sos) Ask(T("Yordam chaqirilsinmi? Xodimlarimiz va joylashuvingiz ko‘radi."), "SOS", { sos = false }, true) { scope.act { val at = car; val x = App.post("/rides/$id/sos", json("lat" to at?.lat, "lng" to at?.lng)) as JSONObject; openUri("tel:${x.s("call")}") } }
}
@Composable fun RowScope.Act(icon: String, s: String, bg: Color = C.soft, fg: Color = C.ink, on: () -> Unit) = Surface(on, Modifier.weight(1f), shape = RoundedCornerShape(14.dp), color = bg, contentColor = fg) { Column(Modifier.padding(vertical = 10.dp, horizontal = 2.dp), Arrangement.spacedBy(4.dp), Alignment.CenterHorizontally) { Ico(icon); Txt(s, size = 12.sp, w = FontWeight.Medium, max = 1) } }
/** Va'da qilingan vaqtgacha qolgan daqiqa */
private fun minsTo(s: String): Int? = utc(s)?.let { Math.ceil((it.time - System.currentTimeMillis()) / 60000.0).toInt() }?.takeIf { it > 0 }
@Composable private fun CodeTile(k: String, v: String) = Tile(Modifier.fillMaxWidth(), C.sand) { Row(verticalAlignment = Alignment.CenterVertically) { Txt(k, Modifier.weight(1f)); Text(v, fontSize = 28.sp, fontWeight = FontWeight.Bold, letterSpacing = 6.sp) } }

@Composable private fun Rides(nav: Nav) {
    var l by remember { mutableStateOf<List<JSONObject>?>(null) }; var end by remember { mutableStateOf(false) }; val scope = rememberCoroutineScope()
    LaunchedEffect(Unit) { scope.act { val a = App.get("/rides/active").rows(); val r = App.get("/rides").rows(); end = r.size < 20; l = a + r.filter { x -> a.none { it.l("id") == x.l("id") } } } }
    Page(T("Safarlar"), nav::back) {
        l?.forEach { x -> Row(Modifier.fillMaxWidth().clickable { nav.go("ride/${x.l("id")}") }.padding(vertical = 4.dp), Arrangement.spacedBy(10.dp), Alignment.CenterVertically) { Car(if (x.s("service") == "delivery") x.s("parcel_size") else x.o("class")!!.s("code"), Modifier.width(72.dp).height(44.dp)); Column(Modifier.weight(1f)) { Txt((x.point("to") ?: x.point("from")!!).title, w = FontWeight.SemiBold, max = 1); Muted(whenAt(x.s("at").ifEmpty { x.s("created_at") }) + " · " + x.point("from")!!.title, max = 1) }; Column(horizontalAlignment = Alignment.End) { Txt(som(x.l("total")), w = FontWeight.SemiBold); statusTag(x.s("status")) } } }
        if (l?.isEmpty() == true) Muted(T("Hali yo‘q")); if (l != null && !end) Btn(T("Yana"), Modifier.fillMaxWidth(), "s") { scope.act { val r = App.get("/rides?before=${l!!.minOf { it.l("id") }}").rows(); end = r.size < 20; l = l!! + r } }
    }
}

@Composable private fun Wallet(nav: Nav) { var w by remember { mutableStateOf<JSONObject?>(null) }; var top by remember { mutableStateOf(false) }; val scope = rememberCoroutineScope(); LaunchedEffect(Unit) { scope.act { w = App.obj("/me/wallet") } }
    Page(T("Hamyon"), nav::back, plain = true, hero = { H(som(w?.l("money") ?: 0), size = 38.sp); Spacer(Modifier.height(18.dp))
        Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Color(0x2EFFFFFF)).clickable(role = Role.Button) { top = true }.padding(16.dp), verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt(T("To‘ldirish"), size = 17.sp, w = FontWeight.SemiBold); Txt("Payme, Click", size = 13.sp) }; Ico("next", 18.dp) } }) { Card { Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt(T("Bonuslar"), size = 17.sp, w = FontWeight.Medium); Muted(T("Bonus bilan to‘lash")) }; Txt(som(w?.l("bonus") ?: 0), size = 17.sp, w = FontWeight.SemiBold) } }; w?.let { Card { H(T("Harakatlar"), size = 18.sp); History(it.list("history")) } } }
    if (top) TopUp { top = false } }

@Composable private fun Returns(nav: Nav) { var l by remember { mutableStateOf<List<JSONObject>?>(null) }; val scope = rememberCoroutineScope(); LaunchedEffect(Unit) { scope.act { l = App.get("/returns").rows() } }
    Page(T("Qaytish reyslari"), nav::back) { Muted(T("Shahriga qaytayotgan haydovchilar arzonroq olib ketadi"), size = 15.sp)
        l?.forEach { x -> Tile(Modifier.fillMaxWidth()) { H("${x.s("from_name")} → ${x.s("to_name")}", size = 18.sp); Muted("${whenAt(x.s("leave_at"))} · ${x.s("color")} ${x.s("car")}"); H(som(x.l("price")), Modifier.padding(vertical = 8.dp), 20.sp); Btn(T("Joy band qilish"), Modifier.fillMaxWidth()) { scope.act { val r = App.post("/returns/${x.l("id")}/take") as JSONObject; nav.go("ride/${r.l("id")}") } } } }
        if (l?.isEmpty() == true) Muted(T("Hali yo‘q")) } }

private val DAYS = listOf("Du", "Se", "Ch", "Pa", "Ju", "Sh", "Ya")
@Composable private fun Profile(nav: Nav) {
    val scope = rememberCoroutineScope(); val me = App.me ?: return; var name by remember { mutableStateOf(me.s("name")) }; var places by remember { mutableStateOf(emptyList<JSONObject>()) }; var people by remember { mutableStateOf(emptyList<JSONObject>()) }; var reg by remember { mutableStateOf(emptyList<JSONObject>()) }; var pass by remember { mutableStateOf(emptyList<JSONObject>()) }; var add by remember { mutableStateOf("") }; var del by remember { mutableStateOf(false) }
    suspend fun load() { places = App.get("/me/places").rows(); people = App.get("/me/people").rows(); if (App.on("regular")) reg = App.get("/me/regular").rows(); if (App.on("pass")) pass = App.get("/me/passes").rows() }
    fun rm(p: String) { scope.act { App.call("DELETE", "/me/$p"); load() } }
    LaunchedEffect(Unit) { scope.act { load() } }
    add.takeIf { it.startsWith("place:") }?.let { k -> BackHandler { add = "" }; return PlaceSearch(T("Manzillarim"), null, { add = "" }) { p -> add = ""; scope.act { App.post("/me/places", p.json().put("kind", k.drop(6))); load() } } }
    if (add == "regular" || add == "pass") { BackHandler { add = "" }; return RouteForm(add, { add = "" }) { add = ""; scope.act { load(); App.refresh() } } }
    Page(T("Profil"), nav::back) {
        Field(name, T("Ismi")) { name = it.take(80) }; Muted(me.s("phone") + if (me.s("rating").isNotEmpty()) " · ★ ${me.s("rating")}" else "", size = 15.sp)
        if (name != me.s("name")) Btn(T("Saqlash"), Modifier.fillMaxWidth()) { scope.act { App.me = App.call("PATCH", "/me", json("name" to name)) as JSONObject } }
        if (App.on("simple_mode")) Toggle(T("Oddiy rejim"), me.b("simple_mode"), T("Yirik tugma va harflar")) { on -> scope.act { App.me = App.call("PATCH", "/me", json("simple_mode" to on)) as JSONObject } }
        if (App.on("referral")) Tile(Modifier.fillMaxWidth()) { Txt(T("Do‘stni taklif qiling"), w = FontWeight.SemiBold); Row(verticalAlignment = Alignment.CenterVertically) { H(me.s("ref_code").uppercase(), Modifier.weight(1f), 26.sp); Btn(T("Ulashish"), kind = "p") { share(App.base + "/?ref=" + me.s("ref_code")) } } }
        Head(T("Manzillarim")); Chips { listOf("home" to "Uy", "work" to "Ish", "other" to "Qo‘shish").forEach { (k, n) -> if (k == "other" || places.none { it.s("kind") == k }) Chip("+ " + T(n)) { add = "place:$k" } } }; places.forEach { p -> Item(T(mapOf("home" to "Uy", "work" to "Ish")[p.s("kind")] ?: ""), p.s("title")) { rm("places/${p.l("id")}") } }
        Head(T("Yaqinlarim")) { add = "person" }; people.forEach { p -> Item(p.s("name"), p.s("phone")) { rm("people/${p.l("id")}") } }
        if (App.on("regular")) { Head(T("Jadval bo‘yicha safarlar")) { add = "regular" }; reg.forEach { p -> Row(verticalAlignment = Alignment.CenterVertically) { Switch(p.b("active"), { on -> scope.act { App.call("PATCH", "/me/regular/${p.l("id")}", json("active" to on)); load() } }); Spacer(Modifier.width(10.dp)); Box(Modifier.weight(1f)) { val z = p.o("route")!!; Item(p.s("hm") + "  " + p.s("days").split(",").mapNotNull { DAYS.getOrNull((it.toIntOrNull() ?: 0) - 1) }.joinToString(", "), "${z.point("from")?.title} → ${z.point("to")?.title}") { rm("regular/${p.l("id")}") } } } } }
        if (App.on("pass")) { Head(T("Doimiy narx")) { add = "pass" }; pass.forEach { p -> Txt(p.s("title")); Muted("${som(p.l("price"))}, ${whenAt(p.s("until_at"))}") } }
        Spacer(Modifier.height(8.dp)); Btn(T("Chiqish"), Modifier.fillMaxWidth(), "s", "out") { scope.act { App.logout(); nav.home() } }; Btn(T("Hisobni o‘chirish"), Modifier.fillMaxWidth(), "d") { del = true }
    }
    if (add == "person") { var n by remember { mutableStateOf("") }; var ph by remember { mutableStateOf("+998") }; Sheet(T("Yaqinlarim"), { add = "" }) { Field(n, T("Ismi")) { n = it.take(80) }; Field(ph, T("Telefoni"), type = KeyboardType.Phone) { ph = it }; Btn(T("Saqlash"), Modifier.fillMaxWidth(), enabled = n.isNotBlank()) { scope.act { App.post("/me/people", json("name" to n, "phone" to ph)); add = ""; load() } } } }
    if (del) Ask(T("Hisobni o‘chirish") + "?", T("O‘chirish"), { del = false }, true) { scope.act { App.call("DELETE", "/me"); App.forget(); nav.home() } }
}
@Composable private fun Head(s: String, add: (() -> Unit)? = null) = Row(Modifier.padding(top = 8.dp), verticalAlignment = Alignment.CenterVertically) { H(s, Modifier.weight(1f), 18.sp); if (add != null) IcoBtn("plus", T("Qo‘shish"), bg = C.soft, on = add) }
@Composable private fun Item(a: String, b: String, rm: () -> Unit) = Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { if (a.isNotEmpty()) Txt(a, w = FontWeight.Medium); Muted(b, size = 14.sp, max = 2) }; IcoBtn("x", T("O‘chirish"), bg = Color.Transparent, tint = C.muted, on = rm) }

/** Jadval bo'yicha safar yoki doimiy narx: yo'nalish va klass */
@Composable private fun RouteForm(kind: String, back: () -> Unit, done: () -> Unit) {
    var a by remember { mutableStateOf<P?>(null) }; var b by remember { mutableStateOf<P?>(null) }; var pick by remember { mutableStateOf("") }; var cls by remember { mutableLongStateOf(App.classes("taxi").first().l("id")) }; var days by remember { mutableStateOf((1..5).toSet()) }; var hm by remember { mutableStateOf("08:00") }; var offer by remember { mutableStateOf<JSONObject?>(null) }; val scope = rememberCoroutineScope()
    if (pick.isNotEmpty()) { BackHandler { pick = "" }; return PlaceSearch(T(if (pick == "a") "Qayerdan" else "Qayerga"), a, { pick = "" }) { if (pick == "a") a = it else b = it; offer = null; pick = "" } }
    Page(T(if (kind == "pass") "Doimiy narx" else "Jadval bo‘yicha safarlar"), back) {
        Column(Modifier.background(C.field, RoundedCornerShape(16.dp))) { AddrRow(a?.title, T("Qayerdan"), false) { pick = "a" }; AddrRow(b?.title, T("Qayerga"), true) { pick = "b" } }
        Chips { App.classes("taxi").forEach { c -> Chip(App.name(c), cls == c.l("id")) { cls = c.l("id"); offer = null } } }
        if (kind == "regular") { Chips { DAYS.forEachIndexed { i, n -> Chip(n, i + 1 in days) { days = if (i + 1 in days) days - (i + 1) else days + (i + 1) } } }; Field(hm, T("Vaqt") + " (08:00)") { hm = it.take(5) } }
        offer?.let { Txt("${som(it.l("price"))} · ${it.i("days")} kun") }
        val body = json("from" to a?.json(), "to" to b?.json(), "class_id" to cls)
        Btn(offer?.let { som(it.l("fee")) + " — " + T("Tasdiqlash") } ?: T(if (kind == "pass") "Narx" else "Saqlash"), Modifier.fillMaxWidth(), enabled = a != null && b != null) { scope.act {
            if (kind == "regular") { App.post("/me/regular", body.put("days", JSONArray(days)).put("hm", hm)); done() } else { val r = App.post("/me/passes", body.put("buy", offer != null)) as JSONObject; if (offer != null) done() else offer = r } } }
    }
}
