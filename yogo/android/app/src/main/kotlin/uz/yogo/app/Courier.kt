package uz.yogo.app

import android.Manifest
import android.content.pm.PackageManager
import android.os.Build
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.animation.core.Animatable
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.gestures.Orientation
import androidx.compose.foundation.gestures.draggable
import androidx.compose.foundation.gestures.rememberDraggableState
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
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.onClick
import androidx.compose.ui.semantics.role
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.IntOffset
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import org.json.JSONObject
import uz.yogo.core.LineService

// Kuryer ilovasi: pastda to'rtta bo'lim, xarita ustida oq panel, asosiy amallar surib tasdiqlanadi.

private val SIZE = mapOf("small" to "Kichik", "medium" to "O‘rta", "big" to "Katta")
private val PAY = mapOf("cash" to "Naqd olasiz", "wallet" to "Hisobdan to‘langan", "company" to "Kompaniya to‘laydi")
/** Sariq ustidagi matn: tungi rejimda ham qora */
private val DARK = Color(0xFF21201F)
private fun transport(code: String) = App.config!!.list("transports").firstOrNull { it.s("code") == code }

/** Surib tasdiqlanadigan tugma. Ekran o'quvchi uchun oddiy bosish ham ishlaydi */
@Composable fun Slide(s: String, sub: String = "", bg: Color = C.yellow, fg: Color = DARK, on: () -> Unit) {
    val x = remember(s) { Animatable(0f) }; val scope = rememberCoroutineScope(); val den = LocalDensity.current
    BoxWithConstraints(Modifier.fillMaxWidth().height(68.dp).clip(CircleShape).background(bg)) {
        val max = with(den) { (maxWidth - 68.dp).toPx() }.coerceAtLeast(1f)
        Box(Modifier.fillMaxSize().semantics(mergeDescendants = true) { role = Role.Button; onClick { on(); true } }
            .draggable(rememberDraggableState { d -> scope.launch { x.snapTo((x.value + d).coerceIn(0f, max)) } }, Orientation.Horizontal, onDragStopped = {
                if (x.value > max * .7f) { x.animateTo(max); on(); delay(700) }; x.animateTo(0f) })) {
            Column(Modifier.align(Alignment.Center).padding(start = 68.dp, end = 20.dp).alpha(1f - x.value / max), horizontalAlignment = Alignment.CenterHorizontally) {
                if (sub.isNotEmpty()) Txt(sub, size = 13.sp, color = fg, max = 1); Txt(s, size = 17.sp, w = FontWeight.SemiBold, color = fg, max = 2, align = TextAlign.Center) }
            Box(Modifier.offset { IntOffset(x.value.toInt(), 0) }.padding(4.dp).size(60.dp).background(Color.White, CircleShape), Alignment.Center) { Ico("go", 28.dp, if (bg == C.yellow) DARK else bg) }
        }
    }
}
/** Hoshiyali mukofot yozuvi */
@Composable private fun Prize(s: String) { val st = TextStyle(fontSize = 22.sp, fontFamily = INTER, fontWeight = FontWeight.Bold, fontStyle = FontStyle.Italic, letterSpacing = 0.sp); val w = with(LocalDensity.current) { 6.dp.toPx() }
    Box(Modifier.padding(horizontal = 4.dp)) { Text(s, Modifier.semantics { contentDescription = "" }, Color(0xFF24307E), style = st.copy(drawStyle = Stroke(w, join = StrokeJoin.Round))); Text(s, color = Color.White, style = st) } }
/** Kulrang karta qatori: belgi, ikki qator matn, qiymat */
@Composable private fun Row2(a: String, b: String = "", v: String = "", icon: String? = null, tint: Color = C.ink, on: (() -> Unit)? = null) =
    Row(Modifier.fillMaxWidth().heightIn(min = 64.dp).clip(RoundedCornerShape(18.dp)).background(C.soft).then(if (on != null) Modifier.clickable(role = Role.Button, onClick = on) else Modifier).padding(horizontal = 14.dp, vertical = 10.dp), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) {
        if (icon != null) Box(Modifier.size(44.dp).background(C.card, RoundedCornerShape(14.dp)), Alignment.Center) { Ico(icon, 24.dp, tint) }
        Column(Modifier.weight(1f)) { Txt(a, size = 16.sp, w = FontWeight.Medium, max = 2); if (b.isNotEmpty()) Txt(b, size = 13.sp, color = C.muted, max = 2) }
        if (v.isNotEmpty()) Txt(v, size = 18.sp, w = FontWeight.SemiBold, max = 1); if (on != null) Ico("next", 18.dp) }
@Composable private fun Title(s: String, tools: @Composable () -> Unit = {}) = Row(Modifier.fillMaxWidth().padding(top = 8.dp, bottom = 6.dp).heightIn(min = 48.dp), verticalAlignment = Alignment.CenterVertically) { H(s, Modifier.weight(1f), 30.sp); tools() }
@Composable private fun Tab(content: @Composable ColumnScope.() -> Unit) = Column(Modifier.fillMaxSize().background(C.card).statusBarsPadding().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 8.dp), Arrangement.spacedBy(12.dp), content = content)

@Composable fun CourierWork(nav: Nav, d: JSONObject, tab: String, setTab: (String) -> Unit, up: () -> Unit) {
    var page by remember { mutableStateOf("") }; val offer = d.o("offer") != null; val busy = offer || d.o("ride") != null; val back = { page = "" }
    LaunchedEffect(offer) { if (offer) { setTab("orders"); page = "" } }
    if (page.isNotEmpty()) BackHandler(onBack = back) else if (tab != "orders") BackHandler { setTab("orders") }
    val bar = !(tab == "orders" && busy); val open: (String) -> Unit = { page = it }
    when (page) {
        "goals" -> Goals(back); "board" -> Board(back, up); "money" -> Money(d, back, up); "set" -> Setup(nav, d, back, up); "transport" -> Transport(d, back, up)
        else -> Column(Modifier.fillMaxSize().background(C.card)) {
            Box(Modifier.weight(1f).then(if (bar) Modifier.consumeWindowInsets(WindowInsets.navigationBars) else Modifier)) { when (tab) { "money" -> Purse(nav, d, open); "talk" -> Talk(nav, d); "me" -> Me(nav, d, open); else -> Orders(nav, d, up, open) { setTab(it) } } }
            if (bar) Row(Modifier.fillMaxWidth().background(C.card).navigationBarsPadding().height(64.dp)) { listOf(Triple("orders", "nav", "Buyurtmalar"), Triple("money", "purse", "Pul"), Triple("talk", "bubble", "Muloqot"), Triple("me", "face", "Profil")).forEach { (k, i, n) -> val c = if (k == tab) C.ink else if (C.dark) Color(0xFF7C8294) else Color(0xFF8B8A88)
                Column(Modifier.weight(1f).fillMaxHeight().clickable(role = Role.Tab) { setTab(k) }.semantics { selected = k == tab }, Arrangement.Center, Alignment.CenterHorizontally) {
                    Box { Ico(i, 26.dp, c); if (k == "talk" && (App.me?.i("unread") ?: 0) > 0) Box(Modifier.align(Alignment.TopEnd).size(10.dp).background(C.card, CircleShape).padding(1.5.dp).background(C.red, CircleShape)) }
                    Txt(T(n), Modifier.padding(top = 3.dp), 12.sp, FontWeight.Medium, c, 1) } } }
        }
    }
}

/** Xarita va panel: bo'sh holat, taklif yoki faol yetkazish */
@Composable private fun Orders(nav: Nav, d: JSONObject, up: () -> Unit, open: (String) -> Unit, go: (String) -> Unit) {
    val scope = rememberCoroutineScope(); val o = d.o("offer"); val r = d.o("ride"); val x = r ?: o?.o("ride"); val on = d.b("online"); val ctl = remember { MapCtl() }
    var me by remember { mutableStateOf<Pin?>(null) }; var gps by remember { mutableStateOf("") }; var line by remember { mutableStateOf(emptyList<P>()) }; var pre by remember { mutableStateOf(emptyList<P>()) }
    LaunchedEffect(on) { while (true) { gps = LineService.state; LineService.last?.let { me = Pin(it.latitude, it.longitude, "me", it.bearing) }; delay(2000) } }
    val a = x?.point("from"); val b = x?.point("to"); val at = me?.let { P("", it.lat, it.lng) }; val going = x != null && x.s("status") !in listOf("started", "arrived")
    LaunchedEffect(x?.l("id")) { line = emptyList(); if (a != null && b != null) quiet { line = App.obj("/route?a=${a.lat},${a.lng}&b=${b.lat},${b.lng}").line("line") } }
    LaunchedEffect(x?.l("id"), going, at != null) { pre = emptyList(); if (going && at != null && a != null) quiet { pre = App.obj("/route?a=${at.lat},${at.lng}&b=${a.lat},${a.lng}").line("line") } }
    fun online() { scope.act { App.post("/driver/online", json("on" to !on)); up() } }
    val ask = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { if (fine()) online() else App.toast = T("Aniq joylashuvga ruxsat bering") }
    fun start() { val need = listOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION) + if (Build.VERSION.SDK_INT >= 33) listOf(Manifest.permission.POST_NOTIFICATIONS) else emptyList(); if (need.all { App.ctx.checkSelfPermission(it) == PackageManager.PERMISSION_GRANTED }) online() else ask.launch(need.toTypedArray()) }
    Column(Modifier.fillMaxSize()) {
        Box(Modifier.weight(1f)) {
            val near = o?.let { v -> at?.let { mins(it, a!!) } ?: Math.ceil(v.optDouble("km") / 26 * 60).toInt() }
            OsmMap(Modifier.fillMaxSize(), listOfNotNull(b?.let { Pin(it.lat, it.lng, "bk", label = "${x.i("minutes")} ${T("daqiqa")}", sub = "${km1(x.optDouble("km"))} ${T("km")}") }, a?.let { if (o != null) Pin(it.lat, it.lng, "ak", label = "$near ${T("daqiqa")}", sub = "${km1(o.optDouble("km"))} ${T("km")}") else Pin(it.lat, it.lng, "ak", label = it.title) }) + cams(me) + listOfNotNull(me), line, pre, if (x != null) Triple(x.l("id"), line.size, pre.size) else me?.let { "me" }, 15.0, ctl = ctl)
            RadarSign(Modifier.align(Alignment.TopCenter).statusBarsPadding().padding(top = 14.dp))
            if (o == null) Column(Modifier.align(Alignment.TopEnd).statusBarsPadding().padding(14.dp), Arrangement.spacedBy(12.dp)) {
                Surface(shape = RoundedCornerShape(18.dp), color = C.card, contentColor = C.ink, shadowElevation = 3.dp) { Column(Modifier.width(48.dp)) { listOf(Triple("plus", "Yaqinlashtirish", 1), Triple("minus", "Uzoqlashtirish", -1)).forEach { (i, n, z) -> Box(Modifier.size(48.dp).clickable(role = Role.Button) { ctl.zoom(z) }.semantics { contentDescription = T(n) }, Alignment.Center) { Ico(i) } } } }
                IcoBtn("gps", T("Mening joyim")) { me?.let { ctl.go(it.lat, it.lng) } ?: run { App.toast = T("Avval liniyaga chiqing") } } }
            if (on && x == null) Row(Modifier.align(Alignment.BottomCenter).padding(16.dp).background(C.yellow, CircleShape).padding(horizontal = 18.dp, vertical = 12.dp), Arrangement.spacedBy(10.dp), Alignment.CenterVertically) { CircularProgressIndicator(Modifier.size(20.dp), DARK, 3.dp, Color(0x3321201F)); Txt(T("Buyurtma qidirilmoqda"), size = 16.sp, color = DARK, w = FontWeight.Medium) }
        }
        Panel(Modifier.heightIn(max = 560.dp), white = true) {
            Box(Modifier.align(Alignment.CenterHorizontally).size(38.dp, 4.dp).background(C.line, CircleShape))
            if (on && gps == "fake_gps") Tile(Modifier.fillMaxWidth(), C.redSoft, 12.dp) { Txt(T("Joylashuv ishonchsiz. Soxta GPS ni o‘chiring"), color = C.red) }
            if (on && !fine()) Tile(Modifier.fillMaxWidth(), C.redSoft, 12.dp, { ask.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION)) }) { Txt(T("Aniq joylashuvga ruxsat bering"), color = C.red) }
            when { o != null -> Offer(o) { s -> uz.yogo.core.Ring.stop(); scope.act({ up() }) { App.post("/driver/offers/${o.o("ride")!!.l("id")}/$s") } }; r != null -> Job(nav, r, at, up); else -> Idle(d, on, open, go, ::online, ::start) }
        }
    }
}

@Composable private fun Idle(d: JSONObject, on: Boolean, open: (String) -> Unit, go: (String) -> Unit, stop: () -> Unit, start: () -> Unit) {
    val t = d.o("today")!!; var goals by remember { mutableStateOf(emptyList<JSONObject>()) }; LaunchedEffect(t.i("rides")) { if (App.on("goals")) quiet { goals = App.get("/driver/goals").rows() } }; val live = goals.filter { it.s("state") != "past" }.take(2); val spent = d.i("line_minutes")
    Row(Modifier.fillMaxWidth().padding(vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) { listOf(listOf("star", T("Reyting"), App.me?.s("rating").orEmpty().ifEmpty { T("Hali yo‘q") }, "me"), listOf("purse", T("{n} ta buyurtma").replace("{n}", "${t.i("rides")}"), som(t.l("sum")), "money")).forEachIndexed { i, (ic, p, q, k) -> if (i > 0) Box(Modifier.size(1.dp, 40.dp).background(C.line))
        Row(Modifier.weight(1f).clip(RoundedCornerShape(14.dp)).clickable(role = Role.Button) { go(k) }.padding(horizontal = 10.dp, vertical = 4.dp), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) { Ico(ic, 30.dp, if (i == 0) Color(0xFF12B53A) else C.ink)
            Column { Row(verticalAlignment = Alignment.CenterVertically) { Txt(p, Modifier.weight(1f, false), 14.sp, max = 1); Ico("next", 14.dp) }; Txt(q, size = 20.sp, w = FontWeight.SemiBold, max = 1) } } } }
    if (live.isNotEmpty()) Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(C.soft).clickable(role = Role.Button) { open("goals") }.padding(horizontal = 16.dp, vertical = 4.dp)) { live.forEachIndexed { i, g -> val ts = g.list("tiers"); val nx = ts.firstOrNull { it.i("n") > g.i("done") }; if (i > 0) HorizontalDivider(color = C.line)
        Row(Modifier.fillMaxWidth().padding(vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt(if (nx == null) T("Bajarildi") else T("Yana {n} ta buyurtma").replace("{n}", "${nx.i("n") - g.i("done")}"), size = 18.sp, w = FontWeight.SemiBold, max = 1); Txt("${g.i("done")}/${(nx ?: ts.last()).i("n")} · " + if (g.b("all_day")) dayName(g.s("day")) else "${g.s("from")} — ${g.s("to")}", size = 14.sp, color = C.muted, max = 1) }; Prize("+${(nx ?: ts.last()).l("sum")} Go") } } }
    Row2(T("Liniyada"), T("kuniga {n} soatgacha").replace("{n}", "${d.i("hours_max")}"), "${spent / 60}:${(spent % 60).toString().padStart(2, '0')}")
    if (on) Btn(T("Liniyadan chiqish"), Modifier.fillMaxWidth().heightIn(min = 60.dp), "s") { stop() } else Slide(T("Liniyaga chiqish"), if (live.isNotEmpty()) T("Bugun Go yig‘ish mumkin") else "", C.blue, Color.White) { start() }
}

/** Manzil qatori: olish yoki topshirish nuqtasi */
@Composable private fun Spot(icon: String, kind: String, title: String, sub: String = "", strong: Boolean = false, tail: @Composable () -> Unit = {}) = Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) {
    Box(Modifier.size(44.dp).background(if (strong) C.yellow else C.soft, RoundedCornerShape(14.dp)), Alignment.Center) { Ico(icon, 23.dp, if (strong) DARK else C.ink) }
    Column(Modifier.weight(1f)) { Txt(kind + if (sub.isNotEmpty()) " · $sub" else "", size = 13.sp, color = C.muted, max = 1); Txt(title, size = if (strong) 19.sp else 16.sp, w = if (strong) FontWeight.SemiBold else FontWeight.Medium, max = 3) }; tail() }
@Composable private fun Parcel(r: JSONObject) = FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) { (listOfNotNull(SIZE[r.s("parcel_size")]?.let { T("Posilka") + ": " + T(it).lowercase() }, T(PAY[r.s("pay")] ?: ""), T("Eshik oldiga qoldirish").takeIf { r.b("leave_door") })).forEach { Txt(it, Modifier.background(C.soft, RoundedCornerShape(10.dp)).padding(horizontal = 11.dp, vertical = 7.dp), 14.sp, FontWeight.Medium) } }

/** Yangi buyurtma: vaqt tugaguncha javob beriladi */
@Composable private fun Offer(o: JSONObject, answer: (String) -> Unit) {
    val r = o.o("ride")!!; var left by remember(r.l("id")) { mutableIntStateOf(o.i("left")) }; val total = remember(r.l("id")) { o.i("left").coerceAtLeast(1) }; Ringing(r.l("id"), o.i("left")); LaunchedEffect(r.l("id")) { while (left > 0) { delay(1000); left-- } }
    Column(Modifier.fillMaxWidth().padding(top = 4.dp), Arrangement.spacedBy(16.dp)) {
        Row { Column(Modifier.weight(1f)) { Txt(T("Yangi yetkazish") + " · ${km1(r.optDouble("km"))} ${T("km")}", size = 15.sp, color = C.muted); H(som(r.l("price")), size = 32.sp); Txt("${T("Sizga")} ${som(r.l("net"))}", size = 15.sp) }
            Box(Modifier.size(52.dp).clip(RoundedCornerShape(16.dp)).background(C.soft).clickable(role = Role.Button) { answer("decline") }.semantics { contentDescription = T("Yo‘q") }, Alignment.Center) { Ico("x", 22.dp) } }
        Parcel(r); Spot("boxf", T("Olish"), r.point("from")!!.title, "${km1(o.optDouble("km"))} ${T("km")}"); r.optJSONArray("stops").objects().forEach { Spot("spot", T("To‘xtash joyi"), it.s("title")) }; r.point("to")?.let { Spot("end", T("Topshirish"), it.title, "${km1(r.optDouble("km"))} ${T("km")}") }
        if (r.s("comment").isNotEmpty()) Tile(Modifier.fillMaxWidth(), pad = 12.dp) { Txt(r.s("comment")) }
        // Tugma foni qolgan vaqtni ko'rsatadi
        Box(Modifier.fillMaxWidth().height(60.dp).clip(RoundedCornerShape(18.dp)).background(if (C.dark) Color(0xFFB8A95A) else Color(0xFFFFF4B0)).clickable(left > 0, role = Role.Button) { answer("accept") }) { Box(Modifier.fillMaxHeight().fillMaxWidth((left / total.toFloat()).coerceIn(0f, 1f)).background(C.yellow)); Txt(T("{s}ga olaman").replace("{s}", som(r.l("price"))), Modifier.align(Alignment.Center), 18.sp, FontWeight.SemiBold, DARK) } }
}

/** Faol yetkazish: olish, so'ng topshirish. Har bosqichda faqat kerakli odam va manzil ko'rinadi */
@Composable private fun Job(nav: Nav, r: JSONObject, at: P?, up: () -> Unit) {
    val scope = rememberCoroutineScope(); val id = r.l("id"); val st = r.s("status"); val drop = st == "started"; var code by remember { mutableStateOf<String?>(null) }; var cancel by remember { mutableStateOf(false) }; val upload = rememberUpload { up() }
    fun step(s: String, body: JSONObject = JSONObject()) { scope.act { App.post("/driver/rides/$id/$s", body); up() } }
    val from = r.point("from")!!; val to = r.point("to") ?: from; val aim = if (drop) to else from; val cl = r.o("client")!!; val rec = r.o("receiver")?.takeIf { it.s("phone").isNotEmpty() }; val who = if (drop && rec != null) rec else cl; val snap = drop && !r.b("has_photo") && (r.b("leave_door") || App.on("delivery_photo"))
    Column(Modifier.fillMaxWidth().padding(top = 4.dp), Arrangement.spacedBy(14.dp)) {
        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) { listOf("Olish" to true, "Topshirish" to drop).forEach { (n, z) -> Column(Modifier.weight(1f), Arrangement.spacedBy(5.dp)) { Box(Modifier.fillMaxWidth().height(5.dp).background(if (z) C.yellow else C.line, CircleShape)); Txt(T(n), size = 13.sp, w = FontWeight.Medium, color = if (z) C.ink else C.muted) } } }
        H(T(when (st) { "accepted" -> "Posilkani olishga boring"; "arrived" -> "Posilkani oling"; else -> "Posilkani yetkazing" }), size = 24.sp)
        Spot(if (drop) "end" else "boxf", T(if (drop) "Topshirish" else "Olish"), aim.title, if (at != null && st != "arrived") "~${mins(at, aim)} ${T("daqiqa")}" else "", true) { Box(Modifier.size(52.dp).clip(CircleShape).background(C.blue).clickable(role = Role.Button) { openUri("google.navigation:q=${aim.lat},${aim.lng}") }.semantics { contentDescription = T("Navigator") }, Alignment.Center) { Ico("nav", 24.dp, Color.White) } }
        if (drop) r.optJSONArray("stops").objects().forEach { Spot("spot", T("To‘xtash joyi"), it.s("title")) }
        Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(C.soft).padding(12.dp), Arrangement.spacedBy(8.dp), Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) { Txt(who.s("name").ifEmpty { T("Mijoz") }, size = 17.sp, w = FontWeight.SemiBold, max = 1); Txt(T(if (who === rec) "Qabul qiluvchi" else "Yuboruvchi"), size = 13.sp, color = C.muted) }
            if (App.on("chat")) IcoBtn("bubble", T("Yozish")) { nav.go("chat/ride/$id") }; IcoBtn("call", T("Qo‘ng‘iroq")) { openUri("tel:${who.s("phone")}") } }
        Parcel(r)
        Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt(som(r.l("total")), size = 20.sp, w = FontWeight.SemiBold); if (r.l("change_from") > 0) Muted("${som(r.l("change_from"))} ${T("dan qaytim")}", size = 14.sp) }; Txt("${T("Sizga")} ${som(r.l("net"))}", size = 15.sp, color = C.muted) }
        if (r.s("comment").isNotEmpty()) Tile(Modifier.fillMaxWidth(), pad = 12.dp) { Muted(T("Izoh")); Txt(r.s("comment")) }
        val shoot = { upload("/driver/rides/$id/photo", emptyMap()) }
        if (drop) Row2(T(if (r.b("has_photo")) "Surat olindi" else "Topshirish suratini olish"), if (snap) T("Yakunlash uchun surat kerak") else "", icon = if (r.b("has_photo")) "check" else "cam", tint = if (r.b("has_photo")) C.green else C.ink, on = shoot)
        Slide(T(when (st) { "accepted" -> "Yetib keldim"; "arrived" -> "Posilkani oldim"; else -> "Topshirdim" })) { when { st == "accepted" -> step("arrived"); st == "arrived" -> if (r.b("need_pin")) code = "start" else step("start"); snap -> shoot(); r.b("need_code") -> code = "done"; else -> step("done") } }
        if (!drop) Box(Modifier.fillMaxWidth().heightIn(min = 44.dp).clip(RoundedCornerShape(14.dp)).clickable(role = Role.Button) { cancel = true }, Alignment.Center) { Txt(T("Voz kechish"), size = 16.sp, w = FontWeight.Medium, color = C.red) }
    }
    code?.let { s -> var v by remember { mutableStateOf("") }; Sheet(T(if (s == "start") "Yuboruvchidan kodni so‘rang" else "Qabul qiluvchi kodi"), { code = null }) { Field(v, T("Kod"), type = KeyboardType.Number) { v = it.filter(Char::isDigit).take(4) }; Btn(T("Tasdiqlash"), Modifier.fillMaxWidth(), enabled = v.length == 4) { code = null; step(s, json((if (s == "start") "pin" else "code") to v)) } } }
    if (cancel) Ask(T("Buyurtmadan voz kechasizmi?"), T("Voz kechish"), { cancel = false }, true) { step("cancel") }
}

/** Pul: yetti kunlik ustunlar, tanlangan kun, yechish, hisob */
@Composable private fun Purse(nav: Nav, d: JSONObject, open: (String) -> Unit) {
    var day by remember { mutableStateOf("") }; var v by remember { mutableStateOf<JSONObject?>(null) }; var go by remember { mutableStateOf<JSONObject?>(null) }; var out by remember { mutableStateOf(false) }; var top by remember { mutableStateOf(false) }; val scope = rememberCoroutineScope(); val money = App.me?.l("money") ?: 0
    LaunchedEffect(day, d.o("today")?.i("rides")) { scope.act { v = App.obj("/driver/day?day=$day"); if (App.on("goals") && go == null) go = App.obj("/driver/go") } }
    Tab {
        Title(T("Pul")) { Row(Modifier.heightIn(min = 44.dp).clip(CircleShape).background(Color(0xFF0A8A50)).clickable(role = Role.Button) { nav.go("help") }.padding(horizontal = 16.dp), Arrangement.spacedBy(8.dp), Alignment.CenterVertically) { Ico("bubble", 18.dp, Color.White); Txt(T("Yordam"), size = 15.sp, w = FontWeight.Medium, color = Color.White) } }
        v?.let { x -> val rows = x.list("chart").takeLast(7); val top1 = rows.maxOf { it.l("y") }.coerceAtLeast(1); val now = x.s("day")
            Row(Modifier.fillMaxWidth().padding(top = 8.dp), Arrangement.spacedBy(6.dp), Alignment.Bottom) { rows.forEach { q -> val b = bar(q.s("x"), q.l("y")); val s = q.s("x") == now; val c = if (s) C.ink else C.muted
                Column(Modifier.weight(1f).clip(RoundedCornerShape(12.dp)).clickable(role = Role.Button) { day = q.s("x") }.semantics(true) { contentDescription = "${b.a} ${b.b}: ${som(b.v)}" }, horizontalAlignment = Alignment.CenterHorizontally) {
                    Txt(if (b.v >= 1_000_000) "${km1(b.v / 1_000_000.0)} mln" else if (b.v >= 1000) "${km1(b.v / 1000.0)}k" else "${b.v}", size = 13.sp, color = c, max = 1); Spacer(Modifier.height(5.dp))
                    Box(Modifier.fillMaxWidth().height((96f * b.v.coerceAtLeast(0) / top1).dp.coerceAtLeast(10.dp)).background(if (s) C.blue else if (C.dark) C.soft else Color(0xFFEFEDEE), RoundedCornerShape(if (b.v * 5 < top1) 5.dp else 12.dp)))
                    Txt(b.a, Modifier.padding(top = 7.dp), 14.sp, FontWeight.Medium, c); Txt(b.b, size = 13.sp, color = c) } } }
            Row2(if (now == rows.last().s("x")) T("Bugun") else dayName(now), T("{n} ta buyurtma").replace("{n}", "${x.i("rides")}"), som(x.l("sum"))) { open("money") } }
        Row(Modifier.fillMaxWidth().heightIn(min = 84.dp).clip(RoundedCornerShape(18.dp)).background(C.soft).clickable(role = Role.Button) { if (money > 0) out = true else top = true }.padding(start = 16.dp, end = 8.dp), verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt(if (money > 0) T("Yechish mumkin: {s}").replace("{s}", som(money)) else T("Hisobni to‘ldiring"), size = 17.sp, w = FontWeight.SemiBold); Txt(T(if (money > 0) "Kutmang, hoziroq so‘rov yuboring" else "Komissiya shu hisobdan olinadi"), size = 13.sp) }; Car(d.s("transport"), Modifier.size(92.dp, 66.dp)) }
        go?.let { w -> Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(C.soft).clickable(role = Role.Button) { open("goals") }.padding(16.dp), Arrangement.spacedBy(14.dp)) { Row(verticalAlignment = Alignment.CenterVertically) { Txt("Yogo Go", Modifier.weight(1f), 17.sp, FontWeight.Medium); Txt("${w.l("balance")} Go", size = 20.sp, w = FontWeight.SemiBold) }
            Box(Modifier.fillMaxWidth().height(6.dp).background(C.line, CircleShape)) { Box(Modifier.fillMaxHeight().fillMaxWidth((w.l("balance").toFloat() / w.l("price").coerceAtLeast(1)).coerceIn(0f, 1f)).background(C.yellow, CircleShape)) }; Txt(T("{n} Go = 24 soat komissiyasiz ish. Go pulga almashtirilmaydi.").replace("{n}", "${w.l("price")}"), size = 13.sp, color = C.muted) } }
        Row2(T("Hisob"), v = som(money), icon = "purse") { open("money") }
        if (App.on("driver_subs")) Row2(T("Obuna"), if (d.s("sub_until").isNotEmpty()) T("Komissiyasiz: {t} gacha").replace("{t}", whenAt(d.s("sub_until"))) else T("Ulanmagan"), icon = "guard") { open("money") }
    }
    if (top) TopUp { top = false }; if (out) Payout({ out = false }) { App.refresh() }
}

@Composable private fun Talk(nav: Nav, d: JSONObject) = Tab { val n = App.me?.i("unread") ?: 0
    Title(T("Muloqot")); d.o("ride")?.takeIf { App.on("chat") }?.let { r -> Row2(r.o("client")!!.s("name").ifEmpty { T("Mijoz") }, T("Faol buyurtma"), icon = "boxf") { nav.go("chat/ride/${r.l("id")}") } }
    if (App.on("desk_chat")) Row2(T("Dispetcher"), T("Buyurtma bo‘yicha tezkor savollar"), icon = "bubble") { nav.go("chat/desk/${App.me?.l("id")}") }
    Row2(T("Yordam"), T("Murojaatlar va telefon"), icon = "guard") { nav.go("help") }; Row2(T("Bildirishnomalar"), T("Xizmat xabarlari"), if (n > 0) "$n" else "", "bell") { nav.go("notices") } }

@Composable private fun Me(nav: Nav, d: JSONObject, open: (String) -> Unit) { val dark = C.dark; val scope = rememberCoroutineScope(); val me = App.me
    Tab {
        Column(Modifier.fillMaxWidth().padding(top = 12.dp, bottom = 8.dp), Arrangement.spacedBy(6.dp), Alignment.CenterHorizontally) { Box(Modifier.size(92.dp).background(C.yellow, CircleShape), Alignment.Center) { Txt(me?.s("name")?.take(1)?.uppercase()?.ifEmpty { "Y" } ?: "Y", size = 38.sp, w = FontWeight.SemiBold, color = DARK) }
            H(me?.s("name").orEmpty(), size = 24.sp); Muted(me?.s("phone").orEmpty() + (me?.s("rating")?.takeIf { it.isNotEmpty() }?.let { " · ★ $it" } ?: ""), size = 15.sp) }
        Row2(T("Harakatlanish turi"), transport(d.s("transport"))?.let(App::name).orEmpty(), icon = d.s("transport").takeIf { it in RIDES } ?: "foot") { open("transport") }
        if (App.on("goals")) Row2(T("Maqsadlar"), T("Buyurtma bajaring, Yogo Go yig‘ing"), icon = "flame") { open("goals") }; if (App.on("board")) Row2(T("Oldindan"), icon = "clock") { open("board") }; Row2(T("Sozlama"), icon = "cog") { open("set") }
        Row(Modifier.fillMaxWidth(), Arrangement.SpaceBetween, Alignment.CenterVertically) { Langs(); IcoBtn("moon", T("Tungi ko‘rinish"), bg = C.soft) { App.setDarkMode(!dark) } }
        Btn(T("Chiqish"), Modifier.fillMaxWidth(), "s", "out") { if (d.b("online")) App.toast = T("Avval liniyadan chiqing") else scope.act { App.logout() } }
    }
}

private val RIDES = setOf("foot", "bike", "scooter", "moto", "car")
/** Harakatlanish turlari ro'yxati: tanlangani sariq belgida */
@Composable fun Rides(sel: String, pick: (String) -> Unit) = Column { App.config!!.list("transports").filter { it.s("code") != "car" }.forEachIndexed { i, t -> val k = t.s("code"); val on = k == sel; if (i > 0) HorizontalDivider(color = C.line)
    Column(Modifier.fillMaxWidth().clickable(role = Role.RadioButton) { pick(k) }.semantics { selected = on }.padding(vertical = 14.dp), Arrangement.spacedBy(10.dp)) {
        Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) { Box(Modifier.size(48.dp).background(if (on) C.yellow else C.soft, RoundedCornerShape(16.dp)), Alignment.Center) { Ico(k.takeIf { it in RIDES } ?: "foot", 26.dp, if (on) DARK else C.ink) }; Column(Modifier.weight(1f)) { Txt(App.name(t), size = 17.sp, w = FontWeight.Medium); Muted(T(if (on) "Tanlangan" else "Istalgan payt almashtirish mumkin"), size = 14.sp) } }
        Txt(T("{n} km gacha buyurtmalar keladi").replace("{n}", t.s("max_km")), size = 16.sp) } } }
@Composable private fun Transport(d: JSONObject, back: () -> Unit, up: () -> Unit) { val scope = rememberCoroutineScope()
    Column(Modifier.fillMaxSize().background(C.card).statusBarsPadding()) { Box(Modifier.fillMaxWidth().padding(6.dp), Alignment.Center) { IcoBtn("back", T("Orqaga"), Modifier.align(Alignment.CenterStart), Color.Transparent, on = back); Txt(T("Harakatlanish turi"), size = 18.sp, w = FontWeight.Medium) }
        Box(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).navigationBarsPadding().padding(horizontal = 18.dp, vertical = 6.dp)) { Rides(d.s("transport")) { k -> scope.act({ up() }) { App.post("/driver/profile", json("transport" to k)) } } } } }
