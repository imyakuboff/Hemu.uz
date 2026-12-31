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
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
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
        p[0] == "help" -> Help(nav)
        p[0] == "returns" -> Returns(nav)
        p[0] == "chat" -> ChatPage("${p[1]}/${p[2]}", nav::back)
    }
}

/** Pastki oyna: xarita ustida turadi */
@Composable fun Panel(m: Modifier = Modifier, footer: (@Composable ColumnScope.() -> Unit)? = null, header: (@Composable ColumnScope.() -> Unit)? = null, content: @Composable ColumnScope.() -> Unit) = Surface(m.fillMaxWidth(), RoundedCornerShape(topStart = 24.dp, topEnd = 24.dp), C.page, C.ink, shadowElevation = 12.dp) {
    Column(Modifier.imePadding()) {
        header?.invoke(this)
        Column(Modifier.weight(1f, false).verticalScroll(rememberScrollState()).then(if (footer == null) Modifier.navigationBarsPadding() else Modifier).padding(10.dp), Arrangement.spacedBy(8.dp), content = content)
        if (footer != null) Column(Modifier.background(C.card).navigationBarsPadding().padding(12.dp), Arrangement.spacedBy(10.dp), content = footer)
    }
}

@Composable private fun ClientHome(nav: Nav, order: MutableState<Order>, extra: MutableState<Extra>) {
    var o by order; var x by extra; val scope = rememberCoroutineScope(); val simple = App.me?.b("simple_mode") == true
    var search by remember { mutableStateOf<String?>(null) }; var onMap by remember { mutableStateOf<String?>(null) }; var menu by remember { mutableStateOf(false) }; var more by remember { mutableStateOf(false) }; var time by remember { mutableStateOf(false) }; var details by remember { mutableStateOf(false) }
    var q by remember { mutableStateOf<JSONObject?>(null) }; var err by remember { mutableStateOf("") }; var cls by remember { mutableLongStateOf(0) }; var wish by remember { mutableStateOf("") }; var pay by remember { mutableStateOf("cash") }; var busy by remember { mutableStateOf(false) }
    var cars by remember { mutableStateOf(emptyList<Pin>()) }; var active by remember { mutableStateOf(emptyList<JSONObject>()) }; var payOpen by remember { mutableStateOf(false) }; var near by remember { mutableStateOf(emptyList<P>()) }; var saved by remember { mutableStateOf(emptyList<JSONObject>()) }
    LaunchedEffect(App.logged) { quiet { near = App.get("/places/suggest?q=" + (o.from?.let { "&lat=${it.lat}&lng=${it.lng}" } ?: "")).rows().take(4).map { P(it.s("title"), it.optDouble("lat"), it.optDouble("lng")) }; if (App.logged) saved = App.get("/me/places").rows() } }
    LaunchedEffect(Unit) { again?.let { o = it; again = null }; if (o.from == null) hereIfAllowed { la, ln -> scope.act { val p = reverse(la, ln); if (o.from == null) o = o.copy(from = p) } } }
    LaunchedEffect(App.logged) { if (App.logged) while (true) { quiet { active = App.get("/rides/active").rows() }; delay(15000) } else active = emptyList() }
    LaunchedEffect(o, App.logged) { q = null; err = ""; if (!o.ready) return@LaunchedEffect; delay(150)
        try { val r = quote(o); q = r; val l = r.list("classes"); if (l.none { it.l("class_id") == cls }) cls = (l.firstOrNull { it.s("code") == wish } ?: l.first()).l("class_id") } catch (e: ApiException) { err = e.message ?: "" } }
    fun set(k: String, p: P) { o = when { k == "from" -> o.copy(from = p); k == "to" -> o.copy(to = p); k == "add" -> o.copy(stops = o.stops + p); else -> o.copy(stops = o.stops.mapIndexed { i, s -> if (i == k.toInt()) p else s }) } }
    search?.let { k -> BackHandler { search = null }; return PlaceSearch(T(when (k) { "from" -> "Qayerdan"; "to" -> "Qayerga"; else -> "To‘xtash joyi" }), o.from, { search = null }, { onMap = k; search = null }) { set(k, it); search = null } }
    if (onMap != null) BackHandler { onMap = null }
    val rent = o.service == "rental"; val sel = q?.list("classes")?.let { l -> l.firstOrNull { it.l("class_id") == cls } ?: l.first() }
    Column(Modifier.fillMaxSize()) {
        Box(Modifier.weight(1f)) {
            val pins = cars + listOfNotNull(o.from?.let { Pin(it.lat, it.lng, "a", label = it.title, sub = if (q == null) T("Shu yerdan olib ketamiz") else "") }, o.to?.takeIf { !rent }?.let { Pin(it.lat, it.lng, "b", label = q?.let { z -> "${z.i("min")} ${T("daqiqa")}" } ?: it.title, sub = q?.let { z -> "${z.optDouble("km")} ${T("km")}" } ?: "") }) + o.stops.map { Pin(it.lat, it.lng, "a") }
            OsmMap(Modifier.fillMaxSize(), pins, q?.line("line").orEmpty(), listOf(o.from, o.to, q?.s("quote_id")).takeIf { o.from != null || o.to != null },
                onTap = { la, ln -> val k = onMap ?: if (o.from == null) "from" else if (o.to == null && !rent) "to" else null; if (k != null) { onMap = null; scope.act { set(k, reverse(la, ln)) } } },
                onCenter = { la, ln -> scope.act { quiet { cars = App.get("/cars?lat=$la&lng=$ln").rows().mapNotNull { carPin(it) } } } })
            Row(Modifier.fillMaxWidth().statusBarsPadding().padding(14.dp), Arrangement.SpaceBetween, Alignment.CenterVertically) {
                if (q == null) IcoBtn("list", T("Menyu"), dot = (App.me?.i("unread") ?: 0) > 0) { menu = true } else IcoBtn("back", T("Orqaga")) { o = o.copy(to = null, stops = emptyList(), service = "taxi") }
                if (onMap != null) Txt(T("Xaritadan tanlash"), Modifier.background(C.navy, RoundedCornerShape(12.dp)).padding(horizontal = 16.dp, vertical = 12.dp), color = Color.White)
                if (App.logged && App.on("cashback")) Column(Modifier.clip(RoundedCornerShape(12.dp)).background(C.hero).clickable { nav.go("wallet") }.padding(horizontal = 14.dp, vertical = 6.dp), horizontalAlignment = Alignment.CenterHorizontally) { Txt("${App.me!!.l("bonus")}", w = FontWeight.Bold, color = Color.White); Txt(T("Bonus"), size = 11.sp, color = Color.White) } }
            val here = rememberHere(); IcoBtn("gps", T("Mening joyim"), Modifier.align(Alignment.BottomEnd).padding(14.dp)) { here { la, ln -> scope.act { set("from", reverse(la, ln)) } } }
        }
        if (onMap == null) Panel(Modifier.heightIn(max = 540.dp), if (sel == null) null else ({ Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
            Square("wallet", T(PAY.getValue(pay))) { payOpen = true }
            Btn("${T("Buyurtma berish")}  ${som(sel.l("total"))}", Modifier.weight(1f), enabled = !busy) { if (!App.logged) nav.go("login") else { busy = true; val c = sel; val it = q!!; scope.act({ busy = false }) {
                    val b = o.json(rentalOf(o, c)).put("quote_id", c.s("quote_id").ifEmpty { it.s("quote_id") }).put("class_id", c.l("class_id")).put("pay", pay).put("comment", x.comment).put("rider_name", x.riderName).put("rider_phone", x.riderPhone).put("receiver_name", x.recName).put("receiver_phone", x.recPhone).put("leave_door", x.leaveDoor).put("use_bonus", x.bonus).put("source", "app")
                    if (x.change > 0 && pay == "cash") b.put("change_from", x.change); val ride = App.post("/rides", b) as JSONObject; o = Order(from = o.from); x = Extra(); nav.go("ride/${ride.l("id")}") } } }
            if (!simple) Square("gear", T("Qo‘shimcha"), o.options.size + listOf(x.comment, o.promo, x.riderPhone).count { s -> s.isNotEmpty() }) { more = true }
        } })) {
            active.firstOrNull()?.let { r -> Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(C.hero).clickable { nav.go("ride/${r.l("id")}") }.padding(14.dp), verticalAlignment = Alignment.CenterVertically) { Txt(r.point("to")?.title ?: r.point("from")!!.title, Modifier.weight(1f), w = FontWeight.SemiBold, color = Color.White, max = 1); statusTag(r.s("status")) } }
            if (!simple) Chips { listOf("taxi" to "Taksi", "delivery" to "Yetkazish", "intercity" to "Shaharlararo", "rental" to "Ijara").filter { it.first == "taxi" || App.on(it.first) }.forEach { (k, n) -> Chip(T(n), o.service == k) { o = o.copy(service = k, stops = if (k == "taxi" || k == "delivery") o.stops else emptyList()); cls = 0 } } }
            if (o.to == null && !rent) WhereTo { search = "to" }
            Card(pad = 4.dp, gap = 0.dp) {
                AddrRow(o.from?.title, T("Qayerdan"), false) { search = "from" }
                o.stops.forEachIndexed { i, s -> HorizontalDivider(Modifier.padding(start = 48.dp), color = C.line); AddrRow(s.title, "", false, "x", T("O‘chirish"), { o = o.copy(stops = o.stops.filterIndexed { j, _ -> j != i }) }) { search = "$i" } }
                if (o.to != null && !rent) { HorizontalDivider(Modifier.padding(start = 48.dp), color = C.line); AddrRow(o.to?.title, T("Qayerga"), true, if (!simple && o.stops.size < 4 && o.service != "intercity") "plus" else null, T("To‘xtash joyi"), { search = "add" }) { search = "to" } }
            }
            if (rent) Chips { App.config!!.list("rentals").distinctBy { it.i("hours") }.forEach { r -> Chip("${r.i("hours")} ${T("soat")}, ${r.i("km")} ${T("km")}", o.hours == r.i("hours")) { o = o.copy(hours = r.i("hours")) } } }
            if (o.service == "delivery") Card { Segment(listOf("small" to "Kichik", "medium" to "O‘rta", "big" to "Katta"), o.size) { o = o.copy(size = it) }
                if (o.ready) { Field(x.recName, T("Qabul qiluvchi")) { x = x.copy(recName = it.take(80)) }; Field(x.recPhone, T("Telefoni"), type = KeyboardType.Phone) { x = x.copy(recPhone = it) }; if (App.on("leave_door")) Toggle(T("Eshik oldiga qoldirish"), x.leaveDoor) { x = x.copy(leaveDoor = it) } } }
            if (err.isNotEmpty()) Card { Txt(err, color = C.red) }
            if (o.ready && q == null && err.isEmpty()) LinearProgressIndicator(Modifier.fillMaxWidth(), C.blue, C.line)
            if (!o.ready && !rent) { if (!simple) Chips { listOf("home" to "Uy", "work" to "Ish").forEach { (k, n) -> val p = saved.firstOrNull { it.s("kind") == k }; Chip((if (p == null) "+ " else "") + T(n)) { if (p != null) set("to", P(p.s("title"), p.optDouble("lat"), p.optDouble("lng"))) else nav.go("me") } }; Chip("+ " + T("Boshqa manzil")) { search = "to" } }
                if (App.on("phrase") && !simple) Card(pad = 8.dp) { Phrase { r -> wish = r.s("class"); if (wish.isNotEmpty()) cls = 0
                    o = o.copy(from = r.point("from") ?: o.from, to = r.point("to") ?: o.to, at = r.s("at").takeIf { it.isNotEmpty() }?.let(::parseTime), options = r.optJSONArray("options")?.let { a -> (0 until a.length()).map(a::getString).toSet() } ?: emptySet()) } }
                if (near.isNotEmpty()) Card(gap = 2.dp) { near.forEach { p -> Place("pin", p.title) { set("to", p) } } } }
            if (sel != null) { val z = q!!; if (App.on("scheduled") && !simple) Chips { Chip(T("Hozir"), o.at == null) { o = o.copy(at = null) }; Chip(o.at?.let(::local) ?: T("Vaqtni tanlash"), o.at != null) { time = true } }
                Card(pad = 8.dp) { Chips { (if (simple) listOf(sel) else z.list("classes")).forEach { k -> ClassCard(if (k.s("kind") == "courier") o.size else k.s("code"), App.name(k.o("name")!!), som(k.l("total")), if (k.l("discount") > 0) k.l("price") else 0, k === sel) { cls = k.l("class_id") } } }
                    if (!simple) { Row(Modifier.fillMaxWidth().heightIn(min = 44.dp).clickable { details = !details }.padding(horizontal = 8.dp), verticalAlignment = Alignment.CenterVertically) { Muted((if (sel.s("kind") == "courier") T("Narx") else "${sel.i("seats")} ${T("kishi")}") + if (z.b("exact") || rent) "" else " · " + T("Yo‘l bo‘ylab taxminiy masofa"), Modifier.weight(1f)); Txt(if (details) "−" else "+", size = 20.sp, color = C.muted) }
                        if (details) Column(Modifier.padding(horizontal = 8.dp)) { val a = sel.optJSONArray("lines"); for (i in 0 until (a?.length() ?: 0)) { val v = a!!.getJSONArray(i); KV(lineName(v.getString(0)), som(v.getLong(1))) }; if (sel.l("discount") > 0) KV(T("Chegirma"), "−" + som(sel.l("discount"))) } } } }
        }
    }
    if (payOpen) Sheet(T("To‘lov usuli"), { payOpen = false }) { val m = App.me?.l("money") ?: 0
        MenuRow("wallet", T("Naqd"), if (pay == "cash") "✓" else "") { pay = "cash"; payOpen = false }
        if (App.logged) MenuRow("wallet", T("Hamyon"), som(m) + if (pay == "wallet") " ✓" else "") { if (m >= (sel?.l("total") ?: 0)) { pay = "wallet"; payOpen = false } else App.toast = T("Hisob") + ": " + som(m) }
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

@Composable private fun AddrRow(v: String?, hint: String, end: Boolean, icon: String? = null, label: String = "", act: () -> Unit = {}, on: () -> Unit) = Row(Modifier.fillMaxWidth().heightIn(min = 52.dp).clickable(onClick = on).padding(start = 14.dp, end = 6.dp), verticalAlignment = Alignment.CenterVertically) {
    Dot(end); Spacer(Modifier.width(14.dp)); Txt(v ?: hint, Modifier.weight(1f), 16.sp, if (v == null) FontWeight.Normal else FontWeight.Medium, if (v == null) C.muted else C.ink, 1); if (icon != null) IconButton(act, Modifier.semantics { contentDescription = label }) { Ico(icon, 20.dp, C.muted) }
}
@Composable private fun ClassCard(code: String, name: String, price: String, old: Long, sel: Boolean, on: () -> Unit) = Surface(on, Modifier.width(128.dp), shape = RoundedCornerShape(16.dp), color = if (sel) C.soft else Color.Transparent, contentColor = C.ink) {
    Column(Modifier.padding(10.dp)) { Car(code, Modifier.fillMaxWidth().height(58.dp)); Txt(price, w = FontWeight.Bold, max = 1); if (old > 0) Text(som(old), color = C.muted, fontSize = 12.sp, textDecoration = TextDecoration.LineThrough); Txt(name, size = 14.sp, color = if (sel) C.ink else C.muted, max = 1) }
}
/** Bosh sahifadagi katta qidiruv tugmasi */
@Composable private fun WhereTo(on: () -> Unit) = Surface(on, Modifier.fillMaxWidth(), shape = RoundedCornerShape(20.dp), color = C.softOn, contentColor = C.ink, border = BorderStroke(2.dp, C.card), shadowElevation = 3.dp) { Row(Modifier.height(68.dp).padding(horizontal = 12.dp), verticalAlignment = Alignment.CenterVertically) { Car("comfort", Modifier.size(82.dp, 48.dp)); Txt(T("Qayerga boramiz?"), Modifier.weight(1f).padding(horizontal = 10.dp), 18.sp, FontWeight.SemiBold); Box(Modifier.size(38.dp).background(C.blue, CircleShape), Alignment.Center) { Ico("next", 20.dp, Color.White) } } }
private val PAY = mapOf("cash" to "Naqd", "wallet" to "Hamyon", "company" to "Kompaniya")
@Composable private fun Square(icon: String, s: String, n: Int = 0, on: () -> Unit) = Surface(on, Modifier.size(64.dp, 54.dp).semantics { contentDescription = s }, shape = RoundedCornerShape(14.dp), color = if (n > 0) C.softOn else C.soft, contentColor = C.ink) { Column(horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.Center) { Ico(icon, 20.dp); Txt(if (n > 0) "+$n" else s, size = 10.sp, max = 1) } }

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
        MenuRow("list", T("Safarlar")) { go("rides") }; MenuRow("wallet", T("Hamyon"), som(App.me!!.l("money"))) { go("wallet") }; MenuRow("bell", T("Bildirishnomalar"), App.me!!.i("unread").takeIf { it > 0 }?.toString() ?: "") { go("notices") }; MenuRow("user", T("Profil")) { go("me") } }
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
    LaunchedEffect(id) { if (b != null) quiet { line = App.obj("/route?a=${a.lat},${a.lng}&b=${b.lat},${b.lng}").line("line") } }
    Column(Modifier.fillMaxSize()) {
        Box(Modifier.weight(1f)) { OsmMap(Modifier.fillMaxSize(), listOfNotNull(Pin(a.lat, a.lng, "a"), b?.let { Pin(it.lat, it.lng, "b", label = "${v.i("minutes")} ${T("daqiqa")}", sub = "${v.optDouble("km")} ${T("km")}") }, car.takeIf { live }), line, line.size to id); IcoBtn("back", T("Orqaga"), Modifier.statusBarsPadding().padding(14.dp)) { nav.home() } }
        val title = if (st == "searching") T("Mashina qidiryapmiz") else if (st == "accepted" && v.s("promise_at").isNotEmpty()) "${T("Yetib keladi")} ~${hm(v.s("promise_at"))}" else T(mapOf("scheduled" to "Rejalashtirilgan", "accepted" to "Yo‘lda", "arrived" to "Yetib keldi", "started" to "Safarda", "done" to "Yakunlandi", "cancelled" to "Bekor qilingan")[st] ?: "Mashina topilmadi")
        Panel(Modifier.heightIn(max = 560.dp), header = { Row(Modifier.fillMaxWidth().then(if (st == "cancelled" || st == "no_car") Modifier.background(C.navy) else if (st == "arrived") Modifier.background(C.go) else Modifier.background(C.hero)).padding(18.dp), verticalAlignment = Alignment.CenterVertically) { H(title, Modifier.weight(1f), 20.sp, Color.White); if (st == "scheduled") Txt(whenAt(v.s("at")), color = Color.White) } }) {
            if (st == "searching") LinearProgressIndicator(Modifier.fillMaxWidth(), C.blue, C.line)
            if (d != null) Card {
                Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { if (d.s("color").isNotEmpty()) Txt(d.s("color")); Txt(d.s("car").ifEmpty { App.name(v.o("class")!!) }, w = FontWeight.SemiBold) }; Car(if (d.s("transport") == "car") v.o("class")!!.s("code") else d.s("transport"), Modifier.size(92.dp, 52.dp)); if (d.s("plate").isNotEmpty()) { Spacer(Modifier.width(8.dp)); Plate(d.s("plate")) } }
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    Box(Modifier.size(46.dp).background(C.blue, CircleShape), Alignment.Center) { Txt(d.s("name").take(1).ifEmpty { "?" }, size = 18.sp, color = Color.White, w = FontWeight.Bold) }
                    Column(Modifier.weight(1f)) { Txt(d.s("name"), w = FontWeight.Medium); if (d.s("rating").isNotEmpty()) Tag("★ ${d.s("rating")}", C.yellow, C.navy) }
                    if (live && App.on("chat")) IcoBtn("chat", T("Yozish"), bg = C.soft) { nav.go("chat/ride/$id") }; if (live) IcoBtn("phone", T("Qo‘ng‘iroq"), bg = C.soft) { openUri("tel:${d.s("phone")}") } }
                if (live) Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) { if (App.on("share")) Btn(T("Ulashish"), Modifier.weight(1f), "s", "share") { share(v.s("share_url")) }; if (App.on("sos")) Btn("SOS", Modifier.weight(1f), "d", "shield") { sos = true } }
            }
            if (v.s("pin").isNotEmpty() && st in listOf("accepted", "arrived")) CodeTile(T("Safar kodi"), v.s("pin")); if (v.s("receiver_code").isNotEmpty() && (can || live)) CodeTile(T("Qabul qiluvchi kodi"), v.s("receiver_code"))
            Card(gap = 0.dp) { Stop(a, false); v.optJSONArray("stops").objects().forEach { Stop(P(it.s("title"), 0.0, 0.0), false) }; if (b != null) Stop(b, true) }
            Card(gap = 0.dp) { KV("${T("Jami")} · ${T(PAY[v.s("pay")] ?: "")}", som(v.l("total")), true); if (v.l("discount") > 0) KV(T("Chegirma"), "−" + som(v.l("discount"))); KV(T("Buyurtma"), "№$id") }
            if (st == "searching" && App.on("raise")) Card { Muted(T("Narxni oshirish")); Chips { listOf(2000, 5000, 10000).forEach { n -> Chip("+" + som(n)) { scope.act { App.post("/rides/$id/raise", json("sum" to n)); load() } } } } }
            if (st == "done" && !v.b("rated")) Card { H(T("Safar qanday o‘tdi?"), size = 19.sp); Row { (1..5).forEach { i -> Txt("★", Modifier.clip(CircleShape).clickable { stars = i }.semantics { contentDescription = "$i" }.padding(horizontal = 6.dp), 38.sp, color = if (i <= stars) Color(0xFFE5A900) else C.line) } }
                if (stars in 1..3) FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) { listOf("late" to "Kechikdi", "dirty" to "Toza emas", "rude" to "Qo‘pol", "driving" to "Haydash", "route" to "Yo‘l", "traffic" to "Tirbandlik", "price" to "Narx", "app" to "Ilova", "weather" to "Ob-havo").forEach { (k, n) -> Chip(T(n), k in why) { why = if (k in why) why - k else why + k } } }
                if (stars > 0) Btn(T("Yuborish"), Modifier.fillMaxWidth()) { scope.act { App.post("/rides/$id/rating", json("stars" to stars, "reasons" to JSONArray(why))); load() } } }
            val money = App.me?.l("money") ?: 0; if (st == "done" && App.on("tips") && v.l("tip") == 0L && money >= 5000) Card { Muted(T("Choychaqa")); Chips { listOf(5000, 10000, 20000).filter { it <= money }.forEach { n -> Chip(som(n)) { scope.act { App.post("/rides/$id/tip", json("sum" to n)); load(); App.refresh() } } } } }
            if (can) Btn(T("Bekor qilish"), Modifier.fillMaxWidth(), "d") { cancel = true }
            if (st in listOf("done", "cancelled", "no_car") && b != null && v.s("service") == "taxi") Btn(T("Qayta buyurtma"), Modifier.fillMaxWidth(), "s") { again = Order(from = a, to = b, stops = v.optJSONArray("stops").objects().map { P(it.s("title"), it.optDouble("lat"), it.optDouble("lng")) }); nav.home() }
        }
    }
    if (cancel) Ask(T("Bekor qilishni tasdiqlaysizmi?"), T("Bekor qilish"), { cancel = false }, true) { scope.act { App.post("/rides/$id/cancel"); load() } }
    if (sos) Ask(T("Yordam chaqirilsinmi? Xodimlarimiz va joylashuvingiz ko‘radi."), "SOS", { sos = false }, true) { scope.act { val at = car; val x = App.post("/rides/$id/sos", json("lat" to at?.lat, "lng" to at?.lng)) as JSONObject; openUri("tel:${x.s("call")}") } }
}
@Composable fun RowScope.Act(icon: String, s: String, bg: Color = C.soft, fg: Color = C.ink, on: () -> Unit) = Surface(on, Modifier.weight(1f), shape = RoundedCornerShape(14.dp), color = bg, contentColor = fg) { Column(Modifier.padding(vertical = 10.dp, horizontal = 2.dp), Arrangement.spacedBy(4.dp), Alignment.CenterHorizontally) { Ico(icon); Txt(s, size = 12.sp, w = FontWeight.Medium, max = 1) } }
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
    Page(T("Hamyon"), nav::back, plain = true, hero = { Txt(T("Hisob")); H(som(w?.l("money") ?: 0), size = 36.sp); Txt("${T("Bonus")}: ${som(w?.l("bonus") ?: 0)}") }) { Btn(T("To‘ldirish"), Modifier.fillMaxWidth()) { top = true }; w?.let { Card { H(T("Harakatlar"), size = 18.sp); History(it.list("history")) } } }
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
