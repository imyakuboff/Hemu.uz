package uz.yogo.app

import android.content.ActivityNotFoundException
import android.content.Intent
import android.speech.RecognizerIntent
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.horizontalScroll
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
import androidx.compose.ui.graphics.asImageBitmap
import kotlinx.coroutines.async
import kotlinx.coroutines.awaitAll
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.delay
import kotlinx.coroutines.withContext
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
data class Extra(val comment: String = "", val change: Int = 0, val riderName: String = "", val riderPhone: String = "", val recName: String = "", val recPhone: String = "", val leaveDoor: Boolean = false, val bonus: Boolean = false, val raise: Int = 0)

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
        p[0] == "trips" -> Trips(nav)
        p[0] == "returns" -> Returns(nav)
        p[0] == "chat" -> ChatPage("${p[1]}/${p[2]}", nav::back)
    }
}

/** Pastki oyna: xarita ustida turadi */
@Composable fun Panel(m: Modifier = Modifier, footer: (@Composable ColumnScope.() -> Unit)? = null, header: (@Composable ColumnScope.() -> Unit)? = null, white: Boolean = false, content: @Composable ColumnScope.() -> Unit) = Surface(m.fillMaxWidth(), RoundedCornerShape(topStart = 28.dp, topEnd = 28.dp), if (white) C.card else C.page, C.ink, shadowElevation = 12.dp) {
    Column(Modifier.imePadding()) {
        header?.invoke(this)
        Column(Modifier.weight(1f, false).verticalScroll(rememberScrollState()).then(if (footer == null) Modifier.navigationBarsPadding() else Modifier).padding(vertical = if (white) 12.dp else 0.dp, horizontal = if (white) 14.dp else 0.dp), Arrangement.spacedBy(8.dp), content = content)
        if (footer != null) Column(Modifier.padding(top = 8.dp).background(C.card, RoundedCornerShape(topStart = 20.dp, topEnd = 20.dp)).navigationBarsPadding().padding(horizontal = 14.dp, vertical = 12.dp), Arrangement.spacedBy(10.dp), content = footer)
    }
}

@Composable private fun ClientHome(nav: Nav, order: MutableState<Order>, extra: MutableState<Extra>) {
    var o by order; var x by extra; val scope = rememberCoroutineScope(); val simple = App.me?.b("simple_mode") == true
    var search by remember { mutableStateOf<String?>(null) }; var back2 by remember { mutableStateOf(false) }; var onMap by remember { mutableStateOf<String?>(null) }; var menu by remember { mutableStateOf(false) }; var more by remember { mutableStateOf(false) }; var time by remember { mutableStateOf(false) }; var svcs by remember { mutableStateOf(false) }
    var q by remember { mutableStateOf<JSONObject?>(null) }; var err by remember { mutableStateOf("") }; var cls by remember { mutableLongStateOf(0) }; var wish by remember { mutableStateOf("") }; var pay by remember { mutableStateOf("cash") }; var busy by remember { mutableStateOf(false) }
    var cars by remember { mutableStateOf(emptyList<JSONObject>()) }; var active by remember { mutableStateOf(emptyList<JSONObject>()) }; var payOpen by remember { mutableStateOf(false) }; var near by remember { mutableStateOf(emptyList<P>()) }; var saved by remember { mutableStateOf(emptyList<JSONObject>()) }
    LaunchedEffect(App.logged) { quiet { near = App.get("/places/suggest?q=" + (o.from?.let { "&lat=${it.lat}&lng=${it.lng}" } ?: "")).rows().take(4).map { P(it.s("title"), it.optDouble("lat"), it.optDouble("lng")) }; if (App.logged) saved = App.get("/me/places").rows() } }
    LaunchedEffect(Unit) { again?.let { o = it; again = null }; if (o.from == null) hereIfAllowed { la, ln -> scope.act { val p = reverse(la, ln); if (o.from == null) o = o.copy(from = p) } } }
    LaunchedEffect(App.logged) { if (App.logged) while (true) { quiet { active = App.get("/rides/active").rows() }; delay(15000) } else active = emptyList() }
    LaunchedEffect(o, App.logged) { q = null; err = ""; if (!o.ready) return@LaunchedEffect; delay(150)
        try { val r = quote(o); q = r; val l = r.list("classes"); if (l.none { it.l("class_id") == cls }) cls = (l.firstOrNull { it.s("code") == wish } ?: l.first()).l("class_id") } catch (e: ApiException) { err = e.message ?: "" } }
    /** Tanlangan xizmatga mos mashina: yuk mashinasi yoki taksi */
    val lorry = App.classes("cargo").map { it.s("code") }; fun mine(x: JSONObject) = (x.s("code") in lorry) == (o.service == "cargo")
    /** Eng yaqin bo'sh mashina necha daqiqada keladi (taxminan); mashina bo'lmasa null */
    fun eta(code: String? = null): Int? = o.from?.let { a -> cars.filter { !it.isNull("lat") && mine(it) && (code == null || it.s("code") == code) }.minOfOrNull { mins(a, P("", it.optDouble("lat"), it.optDouble("lng"))) } }
    fun set(k: String, p: P) { o = when { k == "from" -> o.copy(from = p); k == "to" -> o.copy(to = p); k == "add" -> o.copy(stops = o.stops + p); else -> o.copy(stops = o.stops.mapIndexed { i, s -> if (i == k.toInt()) p else s }) } }
    search?.let { k -> BackHandler { search = null; back2 = false }; return PlaceSearch(T(when (k) { "from" -> "Qayerdan"; "to" -> "Qayerga"; else -> "To‘xtash joyi" }), o.from, { search = null }, { onMap = k; search = null }, if (k == "to") o.from else null, { back2 = true; search = "from" }) { set(k, it); search = if (k == "from" && o.to == null && back2) "to" else null; back2 = false } }
    if (onMap != null) BackHandler { onMap = null }
    val rent = o.service == "rental"; val sel = q?.list("classes")?.let { l -> l.firstOrNull { it.l("class_id") == cls } ?: l.first() }
    val total = (sel?.l("total") ?: 0) + if (App.on("raise") && o.at == null) x.raise else 0; val soon = if (sel == null || o.at != null || rent) null else eta(sel.s("code"))
    fun order() { if (!App.logged) return nav.go("login"); busy = true; val c = sel!!; val it = q!!; scope.act({ busy = false }) {
        val b = o.json(rentalOf(o, c)).put("quote_id", c.s("quote_id").ifEmpty { it.s("quote_id") }).put("class_id", c.l("class_id")).put("pay", pay).put("comment", x.comment).put("rider_name", x.riderName).put("rider_phone", x.riderPhone).put("receiver_name", x.recName).put("receiver_phone", x.recPhone).put("leave_door", x.leaveDoor).put("use_bonus", x.bonus).put("source", "app")
        if (x.change > 0 && pay == "cash") b.put("change_from", x.change); val ride = App.post("/rides", b) as JSONObject; val up = x.raise; val now = o.at == null; o = Order(from = o.from); x = Extra(); nav.go("ride/${ride.l("id")}"); if (up > 0 && now && App.on("raise")) App.post("/rides/${ride.l("id")}/raise", json("sum" to up)) } }
    fun service(k: String) { if (k == "more") svcs = true else if (k != o.service) { cls = 0; o = o.copy(service = k, stops = if (k == "rental") emptyList() else o.stops) } }
    Box(Modifier.fillMaxSize()) { Column(Modifier.fillMaxSize()) {
        Box(Modifier.weight(1f)) {
            val near1 = eta(); val home = q == null
            val pins = cars.filter(::mine).mapNotNull { carPin(it) } + o.stops.map { Pin(it.lat, it.lng, "a") } + listOfNotNull(
                o.to?.takeIf { !rent }?.let { Pin(it.lat, it.lng, "b", label = q?.let { z -> T("{n} da yetib borasiz").replace("{n}", hm2(z.i("min") + (near1 ?: 0), o.at)) } ?: it.title) },
                o.from?.let { Pin(it.lat, it.lng, "here", label = if (home) it.title else "", sub = if (home) T("Olib ketish joyi") else "", min = if (o.at == null) near1 ?: 0 else 0) })
            OsmMap(Modifier.fillMaxSize(), pins, q?.line("line").orEmpty(), fit = listOf(o.from, o.to, q?.s("quote_id")).takeIf { o.from != null || o.to != null }, low = LAP,
                onPin = { p -> if (p.kind == "here" || p.kind == "a") search = "from" else if (p.kind == "b") search = "to" },
                onTap = { la, ln -> val k = onMap ?: if (o.from == null) "from" else if (o.to == null && !rent) "to" else null; if (k != null) { onMap = null; scope.act { set(k, reverse(la, ln)) } } },
                onCenter = { la, ln -> scope.act { quiet { cars = App.get("/cars?lat=$la&lng=$ln").rows() } } })
            Row(Modifier.fillMaxWidth().statusBarsPadding().padding(14.dp), Arrangement.SpaceBetween, Alignment.CenterVertically) {
                if (o.to == null && !rent) IcoBtn("menu", T("Menyu"), dot = (App.me?.i("unread") ?: 0) > 0) { menu = true } else IcoBtn("back", T("Orqaga")) { o = o.copy(to = null, stops = emptyList(), service = "taxi") }
                if (onMap != null) Txt(T("Xaritadan tanlash"), Modifier.background(C.navy, RoundedCornerShape(12.dp)).padding(horizontal = 16.dp, vertical = 12.dp), color = Color.White)
                if (App.logged && App.on("cashback") && q == null) Row(Modifier.clip(RoundedCornerShape(15.dp)).background(C.card).clickable { nav.go("wallet") }.padding(horizontal = 12.dp, vertical = 10.dp).semantics(true) { contentDescription = T("Bonuslar") }, verticalAlignment = Alignment.CenterVertically) { Txt("${App.me!!.l("bonus")}", w = FontWeight.SemiBold); Spacer(Modifier.width(6.dp)); Box(Modifier.size(22.dp).background(C.blue, CircleShape), Alignment.Center) { Txt("Y", size = 13.sp, w = FontWeight.Bold, color = Color.White) } }
            }
            val here = rememberHere(); IcoBtn("nav", T("Mening joyim"), Modifier.align(Alignment.BottomEnd).padding(end = 14.dp, bottom = 14.dp + LAP), tint = Color(0xFF6F737A)) { here { la, ln -> scope.act { set("from", reverse(la, ln)) } } }
        }
        if (onMap == null) Panel(Modifier.lap().heightIn(max = if (q == null) 440.dp else 540.dp), white = o.to == null && !rent, footer = if (sel == null) null else ({
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) { Pill(if (pay == "cash") "cash" else "purse", T(PAY.getValue(pay)), Modifier.weight(1.25f)) { payOpen = true }
                if (!simple) Pill(if (o.at != null) "clock" else "gear", o.at?.let(::local) ?: T("Tafsilotlar"), Modifier.weight(1f), o.options.size + listOf(x.comment, o.promo, x.riderPhone).count { s -> s.isNotEmpty() } + if (x.raise > 0) 1 else 0) { more = true } }
            Btn(T("Buyurtma berish"), Modifier.fillMaxWidth().heightIn(min = 58.dp), enabled = !busy) { order() }
        })) {
            active.firstOrNull()?.let { r -> Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(C.softOn).clickable { nav.go("ride/${r.l("id")}") }.padding(14.dp), verticalAlignment = Alignment.CenterVertically) { Ico("car", tint = C.blue); Txt(r.point("to")?.title ?: r.point("from")!!.title, Modifier.weight(1f).padding(horizontal = 12.dp), w = FontWeight.SemiBold, max = 1); statusTag(r.s("status")) } }
            if (o.to == null && !rent) { if (!simple) { Services(o.service, ::service); Banners() }; if (o.service == "intercity") H(T("Shaharlararo"), size = 19.sp); WhereTo(when (o.service) { "delivery" -> "scooter"; "cargo" -> "truck"; else -> "comfort" }) { search = "to" }; if (o.from == null) Column(Modifier.clip(RoundedCornerShape(20.dp)).background(C.soft)) { AddrRow(null, T("Qayerdan"), false) { search = "from" } } }
            else Card(pad = 0.dp, gap = 0.dp) {
                AddrRow(o.from?.title, T("Qayerdan"), false) { search = "from" }
                o.stops.forEachIndexed { i, x -> Div(); AddrRow(x.title, "", false, { Round("x", T("O‘chirish"), size = 36.dp, ico = 16.dp) { o = o.copy(stops = o.stops.filterIndexed { j, _ -> j != i }) } }) { search = "$i" } }
                if (o.to != null && !rent) { Div(); AddrRow(o.to?.title, T("Qayerga"), true, { if (!simple && o.stops.size < 4 && o.service != "intercity") Round("plus", T("To‘xtash joyi"), size = 36.dp, ico = 20.dp) { search = "add" } }) { search = "to" } }
            }
            if (rent) Chips(Modifier.padding(horizontal = 14.dp)) { App.config!!.list("rentals").distinctBy { it.i("hours") }.forEach { r -> Chip("${r.i("hours")} ${T("soat")}, ${r.i("km")} ${T("km")}", o.hours == r.i("hours")) { o = o.copy(hours = r.i("hours")) } } }
            if (o.to != null || rent) Card(pad = 12.dp, gap = 10.dp) {
                if (!simple) Tabs(o.service, ::service)
                if (o.service == "delivery" && o.to != null) Segment(listOf("small" to "Kichik", "medium" to "O‘rta", "big" to "Katta"), o.size) { o = o.copy(size = it) }
                if (err.isNotEmpty()) Txt(err, Modifier.padding(8.dp), color = C.red)
                if (o.ready && q == null && err.isEmpty()) LinearProgressIndicator(Modifier.fillMaxWidth().padding(vertical = 50.dp), C.blue, C.line)
                if (sel != null) Chips { (if (simple) listOf(sel) else q!!.list("classes")).forEach { k -> ClassCard(k.s("code"), App.name(k.o("name")!!), som(k.l("total")), if (k.l("discount") > 0) k.l("price") else 0, k === sel, if (o.at == null && !rent) eta(k.s("code")) else null, q!!.optDouble("surge", 1.0), if (o.service in listOf("cargo", "delivery")) 0 else k.i("seats")) { if (k === sel) more = !simple else cls = k.l("class_id") } } }
            }
            if (o.service == "delivery" && o.to != null && o.ready) Card { Field(x.recName, T("Qabul qiluvchi")) { x = x.copy(recName = it.take(80)) }; Field(x.recPhone, T("Telefoni"), type = KeyboardType.Phone) { x = x.copy(recPhone = it) }; if (App.on("leave_door")) Toggle(T("Eshik oldiga qoldirish"), x.leaveDoor) { x = x.copy(leaveDoor = it) } }
            if (o.to == null && !rent) { if (!simple) Chips { listOf("home" to "Uy", "work" to "Ish").forEach { (k, n) -> val p = saved.firstOrNull { it.s("kind") == k }; Chip((if (p == null) "+  " else "") + T(n)) { if (p != null) set("to", P(p.s("title"), p.optDouble("lat"), p.optDouble("lng"))) else nav.go("me") } }; Chip("+  " + T("Boshqa manzil")) { search = "to" } }
                (saved.filter { it.s("kind") == "other" }.map { P(it.s("title"), it.optDouble("lat"), it.optDouble("lng")) } + near).distinctBy { it.title }.take(5).forEach { p -> Row(Modifier.fillMaxWidth().clickable { set("to", p) }.padding(vertical = 7.dp, horizontal = 4.dp), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) { Ico("spot", 24.dp, if (C.dark) C.muted else Color(0xFFC9CCD2)); Txt(p.title, Modifier.weight(1f), 16.sp, max = 1); o.from?.let { a -> Muted("~${mins(a, p)} ${T("daqiqa")}", size = 14.sp) } } }
                if (App.on("phrase") && !simple) Phrase { r -> wish = r.s("class"); if (wish.isNotEmpty()) cls = 0
                    o = o.copy(from = r.point("from") ?: o.from, to = r.point("to") ?: o.to, at = r.s("at").takeIf { it.isNotEmpty() }?.let(::parseTime), options = r.optJSONArray("options")?.let { a -> (0 until a.length()).map(a::getString).toSet() } ?: emptySet()) } }
        }
    }
    if (more && sel != null) { val l = q!!.list("classes"); TariffPage(o, x, sel, soon, total, pay, busy, q!!, l.size > 1, saved.any { it.s("title") == o.to?.title }, { more = false }, { cls = l[(l.indexOf(sel) + 1) % l.size].l("class_id") }, { time = true }, { o.to?.let { t -> if (!App.logged) nav.go("login") else scope.act { App.post("/me/places", t.json().put("kind", "other")); saved = App.get("/me/places").rows(); App.toast = T("Saqlandi") } } }, { more = false; order() }) { a, b -> o = a; x = b } } }
    if (svcs) Sheet(T("Xizmatlar"), { svcs = false }) { if (App.on("rental")) Kind("business", T("Ijara"), T("Mashina haydovchisi bilan, soatlab")) { svcs = false; service("rental") }; if (App.on("intercity")) Kind("minivan", T("Shaharlararo"), T("Boshqa shaharga, narxi oldindan ma’lum")) { svcs = false; service("intercity") }; if (App.on("trips")) Kind("comfort", T("Shaharlararo reyslar"), T("O‘rindiq yoki posilka uchun joy oling")) { svcs = false; nav.go("trips") } }
    if (payOpen) Sheet(T("To‘lov usuli"), { payOpen = false }) { val m = App.me?.l("money") ?: 0; Column {
        PayRow("cash", T("Naqd"), "", pay == "cash") { pay = "cash"; payOpen = false }
        if (App.logged) { PayDiv(); PayRow("purse", T("Hamyon"), som(m), pay == "wallet") { if (m >= total) { pay = "wallet"; payOpen = false } else App.toast = T("Hisob") + ": " + som(m) } }
        if (App.logged && App.on("companies")) { PayDiv(); PayRow("box", T("Kompaniya"), "", pay == "company") { pay = "company"; payOpen = false } }
        PayDiv(); PayRow("plus", T("Hamyonni to‘ldirish"), "", null) { payOpen = false; nav.go(if (App.logged) "wallet" else "login") } } }
    if (menu) Menu(nav) { menu = false }
    if (time) WhenPicker({ time = false }) { o = o.copy(at = it) }
}

/** To'rt xizmat: nomi tepada, surati pastda, tanlangani to'q fonda */
@Composable private fun Services(sel: String, on: (String) -> Unit) = Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(8.dp)) {
    TABS.filter { it.third() }.forEach { (k, n, _) -> val me = k == tab(sel); Column(Modifier.weight(1f).clip(RoundedCornerShape(18.dp)).background(if (me) C.softOn else C.soft).clickable(role = Role.Tab) { on(k) }.padding(start = 10.dp, end = 4.dp, top = 10.dp, bottom = 8.dp)) {
        Txt(T(n), size = 13.sp, w = FontWeight.Medium, max = 1); Car(mapOf("taxi" to "economy", "delivery" to "scooter", "cargo" to "truck").getOrDefault(k, "business"), Modifier.padding(top = 6.dp).fillMaxWidth().height(42.dp)) } } }
/** Tarif ustidagi bo'limlar */
@Composable private fun Tabs(sel: String, on: (String) -> Unit) = Row(Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()), Arrangement.SpaceBetween) { TABS.filter { it.third() }.forEach { (k, n, _) -> val me = k == tab(sel); Box(Modifier.height(44.dp).clip(RoundedCornerShape(14.dp)).background(if (me) C.soft else Color.Transparent).clickable(role = Role.Tab) { on(k) }.padding(horizontal = 10.dp), Alignment.Center) { Txt(T(n), size = 15.sp, w = FontWeight.Medium, color = if (me) C.ink else C.muted.copy(alpha = .75f), max = 1) } } }
private val TABS = listOf<Triple<String, String, () -> Boolean>>(Triple("taxi", "Taksi") { true }, Triple("delivery", "Yetkazish") { App.on("delivery") }, Triple("cargo", "Yuk tashish") { App.on("cargo") && App.classes("cargo").isNotEmpty() }, Triple("more", "Xizmatlar") { App.on("rental") || App.on("intercity") || App.on("trips") })
private fun tab(s: String) = if (s == "rental" || s == "intercity") "more" else s
@Composable private fun Kind(car: String, a: String, b: String, on: () -> Unit) = Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(C.soft).clickable(role = Role.Button, onClick = on).padding(14.dp), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) { Car(car, Modifier.size(92.dp, 48.dp)); Column(Modifier.weight(1f)) { Txt(a, size = 17.sp, w = FontWeight.SemiBold); Muted(b) }; Ico("next", 18.dp) }
@Composable private fun Pill(icon: String, s: String, m: Modifier, n: Int = 0, on: () -> Unit) = Row(m.height(46.dp).clip(RoundedCornerShape(14.dp)).background(C.soft).clickable(role = Role.Button, onClick = on).padding(horizontal = 14.dp), Arrangement.spacedBy(10.dp), Alignment.CenterVertically) { Ico(icon, 22.dp, if (icon in listOf("cash", "purse")) C.blue else C.ink); Txt(s, Modifier.weight(1f), 15.sp, max = 1); if (n > 0) Box(Modifier.size(20.dp).background(C.blue, CircleShape), Alignment.Center) { Txt("$n", size = 12.sp, color = Color.White) } }
@Composable private fun PayDiv() = HorizontalDivider(color = C.line)
/** To'lov qatori: o'ngda belgi, on null bo'lsa strelka */
@Composable private fun PayRow(icon: String, s: String, v: String, sel: Boolean?, on: () -> Unit) = Row(Modifier.fillMaxWidth().heightIn(min = 70.dp).clickable(role = if (sel == null) Role.Button else Role.RadioButton, onClick = on), Arrangement.spacedBy(16.dp), Alignment.CenterVertically) {
    Box(if (sel == null) Modifier.size(46.dp, 34.dp).border(1.5.dp, C.line, RoundedCornerShape(10.dp)) else Modifier.size(46.dp).background(C.soft, CircleShape), Alignment.Center) { Ico(icon, 24.dp, if (sel == null) C.ink else C.blue) }
    Txt(s, Modifier.weight(1f), 17.sp); if (v.isNotEmpty()) Muted(v, size = 15.sp); if (sel == null) Ico("next", 20.dp) else Box(Modifier.size(26.dp).border(2.dp, if (sel) C.blue else Color(0xFFBFC3CA), CircleShape), Alignment.Center) { if (sel) Box(Modifier.size(16.dp).background(C.blue, CircleShape)) }
}

/** Tarif tafsiloti: katta surat, narx, tezlashtirish, qo'shimchalar va safar sozlamalari */
@Composable private fun TariffPage(o: Order, x: Extra, k: JSONObject, soon: Int?, total: Long, pay: String, busy: Boolean, q: JSONObject, many: Boolean, kept: Boolean, close: () -> Unit, next: () -> Unit, time: () -> Unit, keep: () -> Unit, go: () -> Unit, set: (Order, Extra) -> Unit) {
    var ask by remember { mutableStateOf("") }; var people by remember { mutableStateOf(emptyList<JSONObject>()) }; BackHandler(onBack = close); LaunchedEffect(Unit) { if (App.logged) quiet { people = App.get("/me/people").rows() } }
    val cargo = o.service == "cargo" || o.service == "delivery"; val line = Modifier.padding(start = 58.dp, end = 16.dp)
    Surface(Modifier.fillMaxSize(), color = C.page, contentColor = C.ink) { Column(Modifier.fillMaxSize()) {
        Column(Modifier.weight(1f).verticalScroll(rememberScrollState()), Arrangement.spacedBy(8.dp)) {
            Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(bottomStart = 28.dp, bottomEnd = 28.dp)).background(C.card).statusBarsPadding().padding(16.dp)) {
                Box(Modifier.fillMaxWidth().heightIn(min = 48.dp), Alignment.Center) { IcoBtn("x", T("Yopish"), Modifier.align(Alignment.CenterStart), on = close); Column(Modifier.padding(horizontal = 56.dp), horizontalAlignment = Alignment.CenterHorizontally) { Txt(o.from?.title.orEmpty(), size = 14.sp, w = FontWeight.Medium, max = 1); if (o.to != null && o.service != "rental") Txt(o.to.title, size = 14.sp, w = FontWeight.Medium, max = 1) } }
                Box(Modifier.fillMaxWidth().padding(vertical = 14.dp), Alignment.Center) { Car(k.s("code"), Modifier.fillMaxWidth().padding(end = if (many) 48.dp else 0.dp).height(150.dp)); if (many) Round("next", T("Keyingi tarif"), Modifier.align(Alignment.CenterEnd), 38.dp, 18.dp, Color(0xFF7D8087), Color.White, next) }
                Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt(App.name(k.o("name")!!), size = 27.sp, w = FontWeight.Bold, max = 2); Muted(listOfNotNull(if (o.at != null) local(o.at) else soon?.let { T("≈ {n} daqiqada keladi").replace("{n}", "$it") }, if (!cargo) "${k.i("seats")} ${T("kishi")}" else null).joinToString(" · "), size = 15.sp) }; Txt(som(total), size = 23.sp, w = FontWeight.Bold, color = C.blue) }
            }
            val opts = if (cargo) emptyList() else App.config!!.list("options"); val fast = App.on("raise") && o.at == null
            if (fast || opts.isNotEmpty()) Card(pad = 0.dp, gap = 0.dp) { if (fast) Go("", T("Qidiruvni tezlashtirish"), if (x.raise > 0) "+" + som(x.raise.toLong()) else "", T("Yuqori narx haydovchini tezroq topadi")) { ask = "raise" }
                opts.forEachIndexed { i, p -> if (i > 0 || fast) HorizontalDivider(Modifier.padding(horizontal = 16.dp), color = C.line); val c = p.s("code"); val on = c in o.options; val f = { set(o.copy(options = if (on) o.options - c else o.options + c), x) }; Go("", App.name(p), "+" + som(p.l("price")), tail = { Flip(App.name(p), on, f) }, on = f) } }
            Card(pad = 0.dp, gap = 0.dp) {
                Go("chat", T("Haydovchiga izoh"), x.comment) { ask = "note" }
                if (App.on("scheduled")) { HorizontalDivider(line, color = C.line); Go("clock", T("Safarni rejalashtirish"), o.at?.let(::local).orEmpty()) { if (o.at == null) time() else ask = "time" } }
                if (o.service != "delivery") { HorizontalDivider(line, color = C.line); Go("user", T("Boshqa odamga buyurtma"), x.riderName.ifEmpty { x.riderPhone }) { ask = "who" } }
                if (App.on("promos")) { HorizontalDivider(line, color = C.line); Go("tag", T("Promokod"), o.promo) { ask = "promo" } }
                if (App.on("change") && pay == "cash") { HorizontalDivider(line, color = C.line); Go("cash", T("Qaytim kerak"), if (x.change > 0) som(x.change.toLong()) else "") { ask = "change" } }
                if (App.on("cashback") && (App.me?.l("bonus") ?: 0) > 0) { HorizontalDivider(line, color = C.line); val f = { set(o, x.copy(bonus = !x.bonus)) }; Go("star", T("Bonus bilan to‘lash"), som(App.me!!.l("bonus")), tail = { Flip(T("Bonus bilan to‘lash"), x.bonus, f) }, on = f) }
                if (o.to != null && o.service != "rental" && !kept) { HorizontalDivider(line, color = C.line); Go("pin", T("Manzilni saqlash")) { keep() } }
            }
            Card { H(T("Narx"), size = 18.sp); Column { val a = k.optJSONArray("lines"); for (i in 0 until (a?.length() ?: 0)) { val v = a!!.getJSONArray(i); KV(lineName(v.getString(0)), som(v.getLong(1))) }; if (k.l("discount") > 0) KV(T("Chegirma"), "−" + som(k.l("discount"))); if (fast && x.raise > 0) KV(T("Qidiruvni tezlashtirish"), "+" + som(x.raise.toLong())) }; if (!q.b("exact") && o.service != "rental") Muted(T("Yo‘l bo‘ylab taxminiy masofa")) }
            Spacer(Modifier.height(4.dp))
        }
        Box(Modifier.background(C.card, RoundedCornerShape(topStart = 24.dp, topEnd = 24.dp)).navigationBarsPadding().padding(14.dp)) { Btn(T("Buyurtma berish"), Modifier.fillMaxWidth().heightIn(min = 58.dp), enabled = !busy, on = go) }
    } }
    val done = { ask = "" }
    when (ask) {
        "raise" -> Sheet(T("Qidiruvni tezlashtirish"), done) { Muted(T("Yuqori narx haydovchini tezroq topadi"), size = 15.sp); FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) { listOf(0, 2000, 5000, 10000).forEach { n -> Chip(if (n == 0) "—" else "+" + som(n.toLong()), x.raise == n) { set(o, x.copy(raise = n)); done() } } } }
        "note" -> One(T("Haydovchiga izoh"), T("Izoh"), x.comment, 400, 3, done) { set(o, x.copy(comment = it)) }
        "promo" -> One(T("Promokod"), T("Promokod"), o.promo, 20, 1, done) { set(o.copy(promo = it.trim()), x) }
        "change" -> Sheet(T("Qaytim kerak"), done) { FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) { listOf(0, 50000, 100000, 200000).forEach { n -> Chip(if (n == 0) "—" else som(n.toLong()), x.change == n) { set(o, x.copy(change = n)); done() } } } }
        "time" -> Sheet(T("Safarni rejalashtirish"), done) { Btn(T("Vaqtni tanlash"), Modifier.fillMaxWidth()) { done(); time() }; Btn(T("Hozir"), Modifier.fillMaxWidth(), "s") { set(o.copy(at = null), x); done() } }
        "who" -> { var n by remember { mutableStateOf(x.riderName) }; var p by remember { mutableStateOf(x.riderPhone) }; Sheet(T("Boshqa odamga buyurtma"), done) { Chips { Chip(T("O‘zim"), p.isEmpty()) { n = ""; p = "" }; people.forEach { h -> Chip(h.s("name"), p == h.s("phone")) { n = h.s("name"); p = h.s("phone") } } }; Field(n, T("Ismi")) { n = it.take(80) }; Field(p, T("Telefoni"), type = KeyboardType.Phone) { p = it }; Btn(T("Saqlash"), Modifier.fillMaxWidth()) { set(o, x.copy(riderName = n, riderPhone = p)); done() } } }
    }
}
@Composable private fun One(title: String, label: String, v: String, max: Int, lines: Int, close: () -> Unit, save: (String) -> Unit) { var s by remember { mutableStateOf(v) }; Sheet(title, close) { Field(s, label, lines = lines) { s = it.take(max) }; Btn(T("Saqlash"), Modifier.fillMaxWidth()) { save(s); close() } } }
@Composable private fun Flip(s: String, v: Boolean, on: () -> Unit) = Switch(v, { on() }, Modifier.semantics { contentDescription = s }, colors = SwitchDefaults.colors(checkedTrackColor = C.blue, uncheckedTrackColor = if (C.dark) C.line else Color(0xFFC3C6CC), uncheckedBorderColor = Color.Transparent, uncheckedThumbColor = Color.White))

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
@Composable private fun Div() = HorizontalDivider(Modifier.padding(start = 60.dp, end = 14.dp), color = C.line)
@Composable private fun AddrRow(v: String?, hint: String, end: Boolean, tail: @Composable () -> Unit = {}, sub: String = "", on: () -> Unit) = Row(Modifier.fillMaxWidth().heightIn(min = 60.dp).clickable(onClick = on).padding(horizontal = 14.dp), verticalAlignment = Alignment.CenterVertically) {
    Dot(end); Spacer(Modifier.width(16.dp)); Txt(v ?: hint, Modifier.weight(1f), 16.sp, color = if (v == null) C.muted else C.ink, max = 1); if (sub.isNotEmpty()) Txt(" $sub", size = 15.sp, color = C.muted, max = 1); Spacer(Modifier.width(8.dp)); if (sub.isEmpty()) Spacer(Modifier.weight(.01f)); tail()
}
@Composable private fun ClassCard(code: String, name: String, price: String, old: Long, sel: Boolean, eta: Int?, surge: Double, seats: Int, on: () -> Unit) = Surface(on, Modifier.width(if (sel) 166.dp else 138.dp), shape = RoundedCornerShape(20.dp), color = if (sel) C.soft else Color.Transparent, contentColor = C.ink) {
    Box { Column(Modifier.padding(horizontal = 12.dp, vertical = 10.dp)) {
        Box { Car(code, Modifier.width(108.dp).height(54.dp).alpha(if (sel) 1f else .55f)); if (eta != null) Txt("$eta ${T("daq")}", Modifier.align(Alignment.BottomStart).offset(y = 6.dp).background(C.card, RoundedCornerShape(7.dp)).padding(horizontal = 7.dp, vertical = 1.dp), 12.sp, FontWeight.Medium, if (sel) C.ink else C.muted) }
        Row(Modifier.padding(top = 10.dp), Arrangement.spacedBy(6.dp), Alignment.CenterVertically) { Txt(name, Modifier.weight(1f, false), 16.sp, color = if (sel) C.ink else C.muted, max = 1); if (sel && seats > 0) { Ico("man", 14.dp); Txt("$seats", size = 15.sp) } }
        Row(Modifier.padding(top = 1.dp), Arrangement.spacedBy(5.dp), Alignment.CenterVertically) { Txt(price, size = 17.sp, w = FontWeight.Bold, color = if (sel) C.ink else C.muted, max = 1); if (old > 0) Text(som(old).substringBeforeLast('\u00a0'), color = C.muted, fontSize = 13.sp, maxLines = 1, textDecoration = TextDecoration.LineThrough) } }
        if (surge > 1) Box(Modifier.align(Alignment.TopEnd).padding(6.dp)) { Bolt(surge) } }
}
/** Admin qo'ygan bannerlar: yonga suriladi, havolasi bo'lsa bosiladi */
@Composable private fun Banners() {
    var l by remember { mutableStateOf(emptyList<JSONObject>()) }; LaunchedEffect(Unit) { quiet { l = App.get("/banners").rows() } }; if (l.isEmpty()) return
    BoxWithConstraints { val w = if (l.size > 1) maxWidth * .92f else maxWidth; Chips { l.forEach { b -> Banner(b, Modifier.width(w)) } } }
}
@Composable private fun Banner(b: JSONObject, m: Modifier) {
    val url = b.s("image"); var img by remember(url) { mutableStateOf<androidx.compose.ui.graphics.ImageBitmap?>(null) }
    LaunchedEffect(url) { if (url.isNotEmpty()) quiet { img = withContext(Dispatchers.IO) { val d = App.api.bytes(url); android.graphics.BitmapFactory.decodeByteArray(d, 0, d.size) }?.asImageBitmap() } }
    val bg = runCatching { Color(android.graphics.Color.parseColor(b.s("color"))) }.getOrDefault(Color(0xFF0B1454)); val link = b.s("url")
    Box(m.height(108.dp).clip(RoundedCornerShape(18.dp)).background(bg).then(if (link.isNotEmpty()) Modifier.clickable { openUri(link) } else Modifier)) {
        img?.let { androidx.compose.foundation.Image(it, null, Modifier.fillMaxSize(), contentScale = androidx.compose.ui.layout.ContentScale.Crop); Box(Modifier.fillMaxSize().background(androidx.compose.ui.graphics.Brush.verticalGradient(listOf(Color.Transparent, Color(0xA6000000))))) }
        Column(Modifier.align(Alignment.BottomStart).padding(14.dp)) { Txt(b.s("title"), size = 17.sp, w = FontWeight.SemiBold, color = Color.White, max = 2); if (b.s("text").isNotEmpty()) Txt(b.s("text"), size = 14.sp, color = Color.White, max = 2) } }
}
/** Bosh sahifadagi katta qidiruv tugmasi: chapda yarim ko'ringan mashina, o'ngda ko'k doira */
@Composable private fun WhereTo(car: String, on: () -> Unit) = Surface(on, Modifier.fillMaxWidth(), shape = RoundedCornerShape(18.dp), color = C.soft, contentColor = C.ink) { Box(Modifier.height(66.dp)) {
    Box(Modifier.fillMaxWidth(.74f).fillMaxHeight().background(C.softOn, RoundedCornerShape(topEnd = 33.dp, bottomEnd = 33.dp)))
    Car(car, Modifier.align(Alignment.CenterStart).offset(x = (-44).dp, y = 3.dp).requiredSize(104.dp, 58.dp))
    Row(Modifier.fillMaxSize().padding(start = 72.dp, end = 14.dp), verticalAlignment = Alignment.CenterVertically) { Txt(T("Qayerga boramiz?"), Modifier.weight(1f), 19.sp, FontWeight.Medium); Box(Modifier.size(38.dp).background(C.blue, CircleShape), Alignment.Center) { Ico("next", 20.dp, Color.White) } } } }
private val PAY = mapOf("cash" to "Naqd", "wallet" to "Hamyon", "company" to "Kompaniya")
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

@Composable private fun Menu(nav: Nav, close: () -> Unit) = Sheet(App.me?.s("name")?.ifEmpty { App.me!!.s("phone") } ?: "Yogo", close) {
    val go = { s: String -> close(); nav.go(s) }; val dark = C.dark
    if (!App.logged) Btn(T("Kirish"), Modifier.fillMaxWidth(), icon = "user") { go("login") } else {
        MenuRow("list", T("Safarlar")) { go("rides") }; MenuRow("purse", T("Hamyon"), som(App.me!!.l("money"))) { go("wallet") }; MenuRow("bell", T("Bildirishnomalar"), App.me!!.i("unread").takeIf { it > 0 }?.toString() ?: "") { go("notices") }; MenuRow("user", T("Profil")) { go("me") } }
    if (App.on("trips")) MenuRow("road", T("Shaharlararo reyslar")) { go("trips") }
    if (App.on("returns")) MenuRow("swap", T("Qaytish reyslari")) { go("returns") }
    MenuRow("car", T("Haydovchi bo‘ling")) { close(); openUri(App.base + "/drive") }
    if (App.logged) MenuRow("chat", T("Yordam")) { go("help") }
    Row(Modifier.fillMaxWidth(), Arrangement.SpaceBetween, Alignment.CenterVertically) { Langs(); IcoBtn("moon", T("Tungi ko‘rinish"), bg = C.soft) { App.setDarkMode(!dark) } }
}
@Composable fun MenuRow(icon: String, s: String, v: String = "", on: () -> Unit) = Row(Modifier.fillMaxWidth().heightIn(min = 52.dp).clickable(onClick = on), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) { Ico(icon, tint = C.blue); Txt(s, Modifier.weight(1f), 16.sp, FontWeight.Medium); if (v.isNotEmpty()) Muted(v, size = 14.sp) }

/** Bitta safar: holat, haydovchi, kuzatish, baho */
@Composable private fun RidePage(nav: Nav, id: Long) {
    var r by remember { mutableStateOf<JSONObject?>(null) }; var car by remember { mutableStateOf<Pin?>(null) }; var line by remember { mutableStateOf(emptyList<P>()) }; val scope = rememberCoroutineScope()
    var stars by remember { mutableIntStateOf(0) }; var why by remember { mutableStateOf(emptySet<String>()) }; var cancel by remember { mutableStateOf(false) }; var sos by remember { mutableStateOf(false) }; var talk by remember { mutableStateOf(false) }; var info by remember { mutableStateOf(false) }
    suspend fun load() { val v = App.obj("/rides/$id"); r = v; car = v.o("driver")?.let { d -> carPin(d, v.o("class")!!.s("code")) } }
    LaunchedEffect(id) { scope.act { load() }; while (true) { delay(7000); if (r?.s("status") !in listOf("done", "cancelled", "no_car")) quiet { load() } } }
    LaunchedEffect(id) { App.events.collect { (e, x) -> val v = r; if (e == "ride") quiet { load() } else if (e == "message") App.toast = T("Xabar") + ": " + x.s("text") else if (e == "car" && v?.o("driver")?.l("id") == x.l("id")) car = carPin(x.put("transport", v!!.o("driver")!!.s("transport")), v.o("class")!!.s("code")) } }
    val v = r ?: return Box(Modifier.fillMaxSize(), Alignment.Center) { CircularProgressIndicator(color = C.blue) }
    val a = v.point("from")!!; val b = v.point("to"); val st = v.s("status"); val d = v.o("driver"); val live = st in listOf("accepted", "arrived", "started"); val can = st in listOf("scheduled", "searching", "accepted", "arrived")
    LaunchedEffect(live || st == "searching") { if (live || st == "searching") TripService.start(App.ctx, id) else TripService.stop(App.ctx) }
    LaunchedEffect(id) { if (b != null) quiet { line = App.obj("/route?a=${a.lat},${a.lng}&b=${b.lat},${b.lng}").line("line") } }
    Column(Modifier.fillMaxSize()) {
        val left = if (st == "accepted") minsTo(v.s("promise_at")) else null
        Box(Modifier.weight(1f)) { OsmMap(Modifier.fillMaxSize(), listOfNotNull(if (st == "accepted" || st == "arrived") Pin(a.lat, a.lng, "here", label = a.title, sub = T("Olib ketish joyi"), min = left ?: 0) else Pin(a.lat, a.lng, if (can) "here" else "a"), b?.let { Pin(it.lat, it.lng, "b", label = "${v.i("minutes")} ${T("daqiqa")}", sub = "${km1(v.optDouble("km"))} ${T("km")}") }, car.takeIf { live }), line, fit = line.size to id, low = LAP); IcoBtn("back", T("Orqaga"), Modifier.statusBarsPadding().padding(14.dp)) { nav.home() }
            if (live && App.on("sos")) IcoBtn("guard", "SOS", Modifier.align(Alignment.BottomEnd).padding(end = 14.dp, bottom = 14.dp + LAP), tint = C.red) { sos = true } }
        val title = if (st == "searching") T("Mashina qidiryapmiz") else if (left != null) T("≈ {n} daqiqada keladi").replace("{n}", "$left") else T(mapOf("scheduled" to "Rejalashtirilgan", "accepted" to "Yo‘lda", "arrived" to "Yetib keldi", "started" to "Safarda", "done" to "Yakunlandi", "cancelled" to "Bekor qilingan")[st] ?: "Mashina topilmadi"); val kind = v.o("class")!!
        Surface(Modifier.lap().fillMaxWidth().heightIn(max = 560.dp), RoundedCornerShape(topStart = 28.dp, topEnd = 28.dp), C.page, C.ink, shadowElevation = 12.dp) { Column(Modifier.verticalScroll(rememberScrollState()).navigationBarsPadding(), Arrangement.spacedBy(8.dp)) {
            Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(28.dp)).background(C.card).padding(horizontal = 18.dp, vertical = 16.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f).padding(end = 10.dp)) { Txt(title, size = 20.sp, w = FontWeight.Bold, color = if (st == "cancelled" || st == "no_car") C.red else Color.Unspecified); Muted(if (d == null) (if (st == "scheduled") whenAt(v.s("at")) else App.name(kind)) else listOf(d.s("color"), d.s("car").ifEmpty { App.name(kind) }).filter { it.isNotEmpty() }.joinToString(" "), size = 15.sp, max = 2) }
                    Column(horizontalAlignment = Alignment.End) { val art = @Composable { m: Modifier -> Car(d?.s("transport")?.takeIf { it.isNotEmpty() && it != "car" } ?: if (kind.s("code") == "courier") v.s("parcel_size") else kind.s("code"), m) }; if (d != null && d.s("plate").isNotEmpty()) { Plate(d.s("plate"), C.soft); art(Modifier.padding(top = 4.dp).size(74.dp, 34.dp)) } else art(Modifier.size(92.dp, 50.dp)) } }
                if (st == "searching") LinearProgressIndicator(Modifier.fillMaxWidth().padding(top = 14.dp), C.blue, C.line)
                if (d != null) { HorizontalDivider(Modifier.padding(vertical = 16.dp), color = C.line)
                    Row(Modifier.fillMaxWidth()) { Disc(d.s("name"), { Box(Modifier.size(64.dp)) { Box(Modifier.fillMaxSize().background(C.blue, CircleShape), Alignment.Center) { Txt(d.s("name").take(1).ifEmpty { "?" }, size = 26.sp, color = Color.White, w = FontWeight.SemiBold) }; if (d.s("rating").isNotEmpty()) Txt(d.s("rating"), Modifier.align(Alignment.TopEnd).offset(x = 14.dp, y = (-4).dp).border(1.dp, C.line, RoundedCornerShape(9.dp)).background(C.card, RoundedCornerShape(9.dp)).padding(horizontal = 6.dp, vertical = 1.dp), 13.sp, FontWeight.Medium) } })
                        if (live) { Disc(T("Haydovchi bilan aloqa"), { DiscIco("contact") }) { talk = true }; Disc(T("Tafsilotlar"), { DiscIco("menu") }) { info = true } } } }
            }
            if (v.s("pin").isNotEmpty() && st in listOf("accepted", "arrived")) CodeTile(T("Safar kodi"), v.s("pin")); if (v.s("receiver_code").isNotEmpty() && (can || live)) CodeTile(T("Qabul qiluvchi kodi"), v.s("receiver_code"))
            Card(Modifier, 18.dp, 14.dp) { Row(verticalAlignment = Alignment.CenterVertically) { Ico(if (v.s("pay") == "cash") "cash" else "purse", 30.dp, C.blue); Column(Modifier.weight(1f).padding(horizontal = 16.dp)) { Txt(T(PAY[v.s("pay")] ?: ""), size = 17.sp); if (v.l("discount") > 0) Muted("−" + som(v.l("discount"))) }; Txt(som(v.l("total")), size = 18.sp, w = FontWeight.Medium) }; HorizontalDivider(color = C.line)
                Path2(a.title, v.optJSONArray("stops").objects().map { it.s("title") }, b?.title); if (can) Txt(T("Buyurtmani bekor qilish"), Modifier.clip(RoundedCornerShape(8.dp)).clickable(role = Role.Button) { cancel = true }.padding(vertical = 6.dp), 16.sp, color = C.blue) }
            if (st == "searching" && App.on("raise")) Card { Muted(T("Narxni oshirish")); Chips { listOf(2000, 5000, 10000).forEach { n -> Chip("+" + som(n)) { scope.act { App.post("/rides/$id/raise", json("sum" to n)); load() } } } } }
            if (st == "done" && !v.b("rated")) Card { H(T("Safar qanday o‘tdi?"), size = 19.sp); Row { (1..5).forEach { i -> Txt("★", Modifier.clip(CircleShape).clickable { stars = i }.semantics { contentDescription = "$i" }.padding(horizontal = 6.dp), 38.sp, color = if (i <= stars) Color(0xFFE5A900) else C.line) } }
                if (stars in 1..3) FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) { listOf("late" to "Kechikdi", "dirty" to "Toza emas", "rude" to "Qo‘pol", "driving" to "Haydash", "route" to "Yo‘l", "traffic" to "Tirbandlik", "price" to "Narx", "app" to "Ilova", "weather" to "Ob-havo").forEach { (k, n) -> Chip(T(n), k in why) { why = if (k in why) why - k else why + k } } }
                if (stars > 0) Btn(T("Yuborish"), Modifier.fillMaxWidth()) { scope.act { App.post("/rides/$id/rating", json("stars" to stars, "reasons" to JSONArray(why))); load() } } }
            val money = App.me?.l("money") ?: 0; if (st == "done" && App.on("tips") && v.l("tip") == 0L && money >= 5000) Card { Muted(T("Choychaqa")); Chips { listOf(5000, 10000, 20000).filter { it <= money }.forEach { n -> Chip(som(n)) { scope.act { App.post("/rides/$id/tip", json("sum" to n)); load(); App.refresh() } } } } }
            if (st in listOf("done", "cancelled", "no_car") && b != null && v.s("service") == "taxi") Card { Btn(T("Qayta buyurtma"), Modifier.fillMaxWidth(), "s") { again = Order(from = a, to = b, stops = v.optJSONArray("stops").objects().map { P(it.s("title"), it.optDouble("lat"), it.optDouble("lng")) }); nav.home() } }
        } }
    }
    if (talk) Sheet(T("Haydovchi bilan aloqa"), { talk = false }) { Column { if (App.on("chat")) { Go("talk", T("Yozish")) { talk = false; nav.go("chat/ride/$id") }; HorizontalDivider(color = C.line) }; Go("call", T("Qo‘ng‘iroq"), d?.s("phone").orEmpty()) { talk = false; openUri("tel:${d?.s("phone")}") } } }
    if (info) Sheet(T("Tafsilotlar"), { info = false }) { Column { KV(T("Buyurtma"), "№$id"); KV(T("Tarif"), App.name(v.o("class")!!)); if (v.optDouble("km") > 0) KV(T("Masofa"), "${km1(v.optDouble("km"))} ${T("km")}"); Spacer(Modifier.height(6.dp))
        if (App.on("share")) Go("send", T("Safarni ulashish")) { info = false; share(v.s("share_url")) }; Go("plus", T("Yana buyurtma"), sub = T("Yaqinlaringiz uchun")) { info = false; nav.home() }; if (App.on("sos")) Go("guard", "SOS", tint = C.red) { info = false; sos = true } } }
    if (cancel) Why("client", T("Bekor qilishni tasdiqlaysizmi?"), T("Bekor qilish"), { cancel = false }) { w -> scope.act { App.post("/rides/$id/cancel", json("reason" to w)); load() } }
    if (sos) Ask(T("Yordam chaqirilsinmi? Xodimlarimiz va joylashuvingiz ko‘radi."), "SOS", { sos = false }, true) { scope.act { val at = car; val x = App.post("/rides/$id/sos", json("lat" to at?.lat, "lng" to at?.lng)) as JSONObject; openUri("tel:${x.s("call")}") } }
}
/** Doira va ostida yozuv */
@Composable private fun RowScope.Disc(s: String, art: @Composable () -> Unit, on: (() -> Unit)? = null) = Column(Modifier.weight(1f).clip(RoundedCornerShape(16.dp)).then(if (on != null) Modifier.clickable(role = Role.Button, onClick = on) else Modifier).padding(top = 4.dp, bottom = 2.dp), horizontalAlignment = Alignment.CenterHorizontally) { art(); Txt(s, Modifier.padding(top = 10.dp, start = 4.dp, end = 4.dp), 14.sp, max = 2, align = androidx.compose.ui.text.style.TextAlign.Center) }
@Composable private fun DiscIco(n: String) = Box(Modifier.size(64.dp).background(C.soft, CircleShape), Alignment.Center) { Ico(n, 30.dp) }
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
