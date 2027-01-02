package uz.yogo.app

import android.Manifest
import androidx.compose.animation.core.Animatable
import androidx.compose.foundation.gestures.Orientation
import androidx.compose.foundation.gestures.draggable
import androidx.compose.foundation.gestures.rememberDraggableState
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.semantics.onClick
import androidx.compose.ui.semantics.role
import androidx.compose.ui.unit.IntOffset
import kotlinx.coroutines.launch
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.graphics.ImageDecoder
import android.graphics.BitmapFactory
import android.net.Uri
import android.os.Build
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import java.io.ByteArrayOutputStream
import java.util.Date
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.delay
import kotlinx.coroutines.withContext
import org.json.JSONObject
import uz.yogo.core.ApiException
import uz.yogo.core.LineService
import uz.yogo.core.Radar
import uz.yogo.core.Ring

private val DOC = mapOf("license" to "Haydovchilik guvohnomasi", "passport" to "Pasport", "selfie" to "Selfi", "car_reg" to "Texpasport", "insurance" to "Sug‘urta", "car_photo" to "Mashina surati")

/** Suratni 1600 px gacha kichraytirib JPEG qiladi (EXIF burilishi ham to'g'rilanadi) */
private suspend fun jpeg(u: Uri): ByteArray = withContext(Dispatchers.IO) {
    val b = if (Build.VERSION.SDK_INT >= 28) ImageDecoder.decodeBitmap(ImageDecoder.createSource(App.ctx.contentResolver, u)) { d, i, _ -> d.allocator = ImageDecoder.ALLOCATOR_SOFTWARE; val k = maxOf(i.size.width, i.size.height) / 1600f; if (k > 1) d.setTargetSize((i.size.width / k).toInt().coerceAtLeast(1), (i.size.height / k).toInt().coerceAtLeast(1)) }
    else App.ctx.contentResolver.openInputStream(u)!!.use { BitmapFactory.decodeStream(it, null, BitmapFactory.Options().apply { inSampleSize = 2 })!! }
    ByteArrayOutputStream().also { b.compress(Bitmap.CompressFormat.JPEG, 85, it) }.toByteArray()
}
/** Surat tanlash va yuborish */
@Composable internal fun rememberUpload(done: suspend () -> Unit): (String, Map<String, String>) -> Unit {
    val scope = rememberCoroutineScope(); var job by remember { mutableStateOf<Pair<String, Map<String, String>>?>(null) }
    val pick = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { u -> val j = job; if (u != null && j != null) scope.act { val b = try { jpeg(u) } catch (_: java.io.IOException) { throw ApiException("file", T("Surat ochilmadi")) }; withContext(Dispatchers.IO) { App.api.upload(j.first, b, j.second) }; done() } }
    return { p, f -> job = p to f; pick.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)) }
}

@Composable fun DriverScreens(nav: Nav) {
    var d by remember { mutableStateOf<JSONObject?>(null) }; var err by remember { mutableStateOf("") }; val scope = rememberCoroutineScope()
    suspend fun load() { try { d = App.obj("/driver"); App.me = d!!.o("me"); err = "" } catch (e: ApiException) { if (e.code == "not_driver") err = e.message ?: ""; throw e } }
    val up: () -> Unit = { scope.act { load() } }
    LaunchedEffect(Unit) { up(); while (true) { delay(5000); quiet { load() } } }
    LaunchedEffect(Unit) { App.events.collect { (e, x) -> if (e == "offer" || e == "ride") quiet { load() } else if (e == "radio" && x.l("user_id") != App.me?.l("id")) App.toast = T("Ratsiya") + ": " + x.s("name") else if (e == "message" && !nav.top.startsWith("chat")) App.toast = T("Xabar") + ": " + x.s("text") } }
    // Liniyada bo'lsa xizmat ishlab turadi: ilova yopilsa ham joylashuv ketadi
    val line = d?.b("online") == true; LaunchedEffect(line, d == null) { if (d != null) { if (line) { if (fine()) LineService.start(App.ctx) } else LineService.stop(App.ctx) } }
    val v = d; val p = nav.top.split("/")
    when {
        err.isNotEmpty() -> Page("Yogo") { Txt(err); Btn(T("Chiqish"), Modifier.fillMaxWidth(), "s") { scope.act { App.logout() } } }
        v == null -> Box(Modifier.fillMaxSize(), Alignment.Center) { CircularProgressIndicator(color = C.blue) }
        p[0] == "chat" -> ChatPage("${p[1]}/${p[2]}", nav::back)
        p[0] == "help" -> Help(nav)
        p[0] == "notices" -> Notices(nav)
        p[0] == "notice" -> NoticePage(nav, p[1].toLong())
        v.s("status") == "approved" -> Work(nav, v, up)
        v.s("status") in listOf("draft", "rejected") -> Join(v) { load() }
        else -> Waiting(nav, v)
    }
}

/** Ariza yuborilgan yoki hisob bloklangan */
@Composable private fun Waiting(nav: Nav, d: JSONObject) { val scope = rememberCoroutineScope(); val wait = d.s("status") == "pending"
    Page(T(if (wait) "Ariza tekshirilmoqda" else "Hisob bloklangan"), tools = { Langs() }, plain = true) {
        Card { Car(App.carClasses().firstOrNull { it.l("id") == d.l("class_id") }?.s("code") ?: "economy", Modifier.fillMaxWidth().height(150.dp)); Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) { Txt(listOf(d.s("color"), d.s("car")).filter { it.isNotEmpty() }.joinToString(" "), Modifier.weight(1f), 17.sp, FontWeight.SemiBold, max = 2); if (d.s("plate").isNotEmpty()) Plate(d.s("plate"), C.soft) } }
        if (wait) Card(gap = 0.dp) { listOf("Ariza yuborildi" to "Ma’lumot va hujjatlaringiz bizda", "Hujjatlar tekshirilmoqda" to "Ma’lumotlaringiz xodimlarda. Javob bildirishnomada keladi.", "Liniyaga chiqasiz" to "Tasdiqlangach shu ekran o‘zi ochiladi").forEachIndexed { i, (a, b) -> Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min)) {
            Column(Modifier.width(34.dp).fillMaxHeight(), horizontalAlignment = Alignment.CenterHorizontally) { Box(Modifier.size(30.dp).background(if (i == 0) C.pickup else if (i == 1) C.blue else C.soft, CircleShape), Alignment.Center) { Ico(listOf("check", "clock", "car")[i], 17.dp, if (i < 2) Color.White else C.muted) }; if (i < 2) Box(Modifier.width(2.dp).weight(1f).background(if (i == 0) C.pickup else C.line)) }
            Column(Modifier.padding(start = 14.dp, bottom = if (i < 2) 20.dp else 0.dp, top = 4.dp)) { Txt(T(a), size = 16.sp, w = FontWeight.SemiBold, color = if (i == 2) C.muted else C.ink); Muted(T(b), size = 14.sp) } } } }
        else Card { Txt(d.s("reject_reason").ifEmpty { T("Yordam xizmatiga yozing.") }) }
        Card { Btn(T("Yordam"), Modifier.fillMaxWidth(), "s", "chat") { nav.go("help") }; Btn(T("Chiqish"), Modifier.fillMaxWidth(), "s", "out") { scope.act { App.logout() } } }
    }
}

private val MODELS = listOf("Chevrolet Cobalt", "Chevrolet Gentra", "Chevrolet Nexia 3", "Chevrolet Onix", "Chevrolet Lacetti", "Chevrolet Malibu", "Chevrolet Tracker", "BYD Song Plus", "BYD Chazor", "Kia K5", "Hyundai Staria")
private val TRUCKS = listOf("Isuzu NPR", "Isuzu NQR", "Hyundai Porter", "Ford Transit", "GAZelle", "Foton Aumark", "JAC N56")
private val COLORS = listOf("Oq" to 0xFFFFFFFF, "Qora" to 0xFF17191F, "Kumush" to 0xFFC5C9D0, "Kulrang" to 0xFF7B808A, "Ko‘k" to 0xFF1F57C8, "Qizil" to 0xFFC92A2F, "Sariq" to 0xFFF6BF1B, "Yashil" to 0xFF2C8A4B)
private val HINT = mapOf("license" to "Old tomoni, muddati ko‘rinsin", "passport" to "Surat va ism yozilgan sahifa", "selfie" to "Yuzingiz aniq ko‘rinsin", "car_reg" to "Old tomoni, raqami o‘qilsin", "insurance" to "Amaldagi polis", "car_photo" to "Oldidan, raqami ko‘rinsin")
private val DICO = mapOf("license" to "qr", "passport" to "user", "selfie" to "face", "car_reg" to "list", "insurance" to "shield", "car_photo" to "car")

/** Ro'yxatdan o'tish: ish turi, mashina, hujjatlar, tekshirish. Har qadam serverga saqlanadi, ilova yopilsa davom etadi */
@Composable private fun Join(d: JSONObject, reload: suspend () -> Unit) {
    val scope = rememberCoroutineScope(); val docs = d.list("docs"); val ready = docs.count { it.s("status") in listOf("pending", "ok") }; val set = d.s("plate").isNotEmpty(); val all = App.carClasses()
    var name by remember { mutableStateOf(App.me?.s("name").orEmpty()) }; var car by remember { mutableStateOf(d.s("car")) }; var color by remember { mutableStateOf(d.s("color")) }; var plate by remember { mutableStateOf(d.s("plate")) }; var year by remember { mutableStateOf(d.s("year")) }; var cls by remember { mutableLongStateOf(d.l("class_id").takeIf { it > 0 } ?: all.first().l("id")) }; var date by remember { mutableStateOf("") }; var busy by remember { mutableStateOf(false) }
    val steps = listOf("Ish turi", "Mashina", "Hujjatlar", "Tekshirish"); var at by remember { mutableIntStateOf(if (!set) 0 else steps.size - 2) }; val now = steps[at]; val mine = all.firstOrNull { it.l("id") == cls } ?: all.first(); val upload = rememberUpload(reload)
    if (at > 0) BackHandler { at-- }
    fun save(then: () -> Unit) { busy = true; scope.act({ busy = false }) { App.me = App.call("PATCH", "/me", json("name" to name.trim())) as JSONObject; App.post("/driver/profile", json("car" to car.trim(), "color" to color, "plate" to plate, "year" to year, "class_id" to cls)); reload(); then() } }
    Column(Modifier.fillMaxSize().background(C.page).imePadding()) {
        Column(Modifier.background(C.card).statusBarsPadding().padding(start = 8.dp, end = 12.dp, top = 6.dp, bottom = 14.dp)) {
            Row(Modifier.heightIn(min = 48.dp), verticalAlignment = Alignment.CenterVertically) { if (at > 0) IcoBtn("back", T("Orqaga"), bg = Color.Transparent) { at-- } else Spacer(Modifier.width(8.dp)); Txt(T("Haydovchi bo‘ling"), Modifier.weight(1f), 18.sp, FontWeight.SemiBold, max = 1); Langs() }
            Row(Modifier.padding(start = 8.dp, top = 8.dp).semantics(true) { contentDescription = "${at + 1}/${steps.size}" }, Arrangement.spacedBy(6.dp)) { steps.forEachIndexed { i, _ -> Box(Modifier.weight(1f).height(5.dp).background(if (i <= at) C.blue else C.line, CircleShape)) } }
        }
        Column(Modifier.weight(1f).verticalScroll(rememberScrollState()).padding(vertical = 10.dp), Arrangement.spacedBy(8.dp)) {
            if (d.s("reject_reason").isNotEmpty()) Card { Txt(d.s("reject_reason"), color = C.red) }
            when (now) {
                "Ish turi" -> {
                    Card { H(T("Ismingiz kim?"), size = 20.sp); Field(name, T("Ismi")) { name = it.take(80) } }
                    Card { H(T("Qanday ishlaysiz?"), size = 20.sp); listOf("taxi" to "Yo‘lovchi tashish", "cargo" to "Yuk tashish").forEach { (k, n) -> val l = App.classes(k); if (l.isNotEmpty()) { Muted(T(n), Modifier.padding(top = 4.dp), 14.sp); l.forEach { c -> val me = c.l("id") == cls
                        Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(if (me) C.softOn else C.soft).clickable(role = Role.RadioButton) { cls = c.l("id") }.padding(horizontal = 14.dp, vertical = 10.dp), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) { Car(c.s("code"), Modifier.size(88.dp, 46.dp)); Column(Modifier.weight(1f)) { Txt(App.name(c), size = 16.sp, w = FontWeight.SemiBold, max = 1); Muted(T("{n}-yildan yangi mashina").replace("{n}", c.s("min_year"))) }; Box(Modifier.size(24.dp).border(2.dp, if (me) C.blue else Color(0xFFBFC3CA), CircleShape), Alignment.Center) { if (me) Box(Modifier.size(14.dp).background(C.blue, CircleShape)) } } } } } }
                }
                "Mashina" -> {
                    Card { Car(mine.s("code"), Modifier.fillMaxWidth().height(120.dp)); Txt(App.name(mine), Modifier.fillMaxWidth(), 15.sp, color = C.muted, align = TextAlign.Center) }
                    Card { H(T("Marka va model"), size = 18.sp); Chips { (if (mine.s("kind") == "cargo") TRUCKS else MODELS).forEach { m -> Chip(m, car == m) { car = m } } }; Field(car, T("Marka va model")) { car = it.take(80) }; Field(year, T("Yili"), type = KeyboardType.Number) { year = it.filter(Char::isDigit).take(4) } }
                    Card { Row { H(T("Rangi"), Modifier.weight(1f), 18.sp); Txt(T(color), size = 16.sp, color = C.muted) }; Row(Modifier.fillMaxWidth(), Arrangement.SpaceBetween) { COLORS.forEach { (n, k) -> val me = color == n; Box(Modifier.size(38.dp).border(if (me) 3.dp else 1.dp, if (me) C.blue else C.line, CircleShape).padding(if (me) 5.dp else 3.dp).background(Color(k), CircleShape).border(1.dp, C.line, CircleShape).clip(CircleShape).clickable(role = Role.RadioButton) { color = n }.semantics { contentDescription = T(n) }) } } }
                    Card { Row(Modifier.heightIn(min = 36.dp), verticalAlignment = Alignment.CenterVertically) { H(T("Davlat raqami"), Modifier.weight(1f), 18.sp); if (plate.length >= 8) Plate(plate, C.soft) }; Field(plate, T("Davlat raqami") + " (01A123BC)") { plate = it.uppercase().filter(Char::isLetterOrDigit).take(10) } }
                }
                "Hujjatlar" -> {
                    Card { Row(verticalAlignment = Alignment.CenterVertically) { H(T("Hujjatlar"), Modifier.weight(1f), 20.sp); Tag("$ready/${docs.size}", if (ready == docs.size) C.greenSoft else C.soft, if (ready == docs.size) C.green else C.ink) }; Muted(T("Har birini suratga oling: yorug‘ joyda, to‘liq va yaltiramasin."), size = 14.sp) }
                    docs.forEach { x -> val k = x.s("kind"); val st = x.s("status"); val ok = st in listOf("pending", "ok"); Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(C.card).clickable(role = Role.Button) { if (k == "license" || k == "insurance") date = k else upload("/driver/documents", mapOf("kind" to k)) }.padding(16.dp), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) {
                        Box(Modifier.size(46.dp).background(if (ok) C.pickup else C.soft, RoundedCornerShape(14.dp)), Alignment.Center) { Ico(if (ok) "check" else DICO[k] ?: "list", 24.dp, if (ok) Color.White else C.blue) }
                        Column(Modifier.weight(1f)) { Txt(T(DOC[k] ?: k), size = 16.sp, w = FontWeight.Medium); if (x.s("reason").isNotEmpty()) Txt(x.s("reason"), size = 13.sp, color = C.red) else Muted(T(if (ok) "Yuklandi" else HINT[k] ?: "")) }
                        if (ok) Txt(T("Almashtirish"), size = 14.sp, color = C.blue) else Box(Modifier.size(40.dp).background(C.blue, CircleShape), Alignment.Center) { Ico("cam", 20.dp, Color.White) } } }
                }
                else -> Card { H(T("Ma’lumotlarni tekshiring"), size = 20.sp); Txt(T("Hammasi to‘g‘ri bo‘lsa, arizani yuboring. Xodimlar hujjatlarni ko‘rib chiqadi."), color = C.muted); Column { KV(T("Ismi"), name); KV(T("Tarif"), App.name(mine)); KV(T("Mashina"), d.s("car")); KV(T("Rangi"), T(d.s("color"))); KV(T("Yili"), d.s("year")); KV(T("Hujjatlar"), "$ready/${docs.size}") }; Plate(d.s("plate"), C.soft); Txt(T("O‘zgartirish"), Modifier.clip(RoundedCornerShape(8.dp)).clickable(role = Role.Button) { at = 0 }.padding(vertical = 6.dp), 16.sp, color = C.blue) }
            }
            if (at == 0) Txt(T("Chiqish"), Modifier.fillMaxWidth().clickable(role = Role.Button) { scope.act { App.logout() } }.padding(14.dp), 15.sp, color = C.muted, align = TextAlign.Center)
        }
        Box(Modifier.background(C.card, RoundedCornerShape(topStart = 24.dp, topEnd = 24.dp)).navigationBarsPadding().padding(14.dp)) {
            val ok = !busy && when (now) { "Ish turi" -> name.isNotBlank(); "Mashina" -> car.isNotBlank() && color.isNotBlank() && plate.length >= 5 && year.length == 4; "Hujjatlar" -> ready == docs.size; else -> set && ready == docs.size }
            Btn(T(if (at == steps.lastIndex) "Tekshiruvga yuborish" else "Davom etish"), Modifier.fillMaxWidth().heightIn(min = 58.dp), enabled = ok) { when (now) { "Mashina" -> save { at++ }; "Tekshirish" -> { busy = true; scope.act({ busy = false }) { App.post("/driver/apply"); reload() } }; else -> at++ } }
        }
    }
    if (date.isNotEmpty()) DocDate({ date = "" }) { val k = date; date = ""; upload("/driver/documents", mapOf("kind" to k, "expires_on" to it)) }
}
@OptIn(ExperimentalMaterial3Api::class)
@Composable private fun DocDate(close: () -> Unit, pick: (String) -> Unit) { val s = rememberDatePickerState(); DatePickerDialog(close, { TextButton({ pick(java.time.Instant.ofEpochMilli(s.selectedDateMillis!!).toString().take(10)) }, enabled = s.selectedDateMillis != null) { Text(T("Suratni tanlash")) } }) { DatePicker(s, title = { Txt(T("Amal qilish muddati"), Modifier.padding(24.dp, 16.dp)) }) } }

internal fun fine() = App.ctx.checkSelfPermission(Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED

@Composable private fun Work(nav: Nav, d: JSONObject, up: () -> Unit) {
    var tab by remember { mutableStateOf("line") }; var menu by remember { mutableStateOf(false) }; val offer = d.o("offer") != null; val home = { tab = "line" }; val dark = C.dark; val scope = rememberCoroutineScope()
    LaunchedEffect(offer) { if (offer) { tab = "line"; menu = false } }
    if (tab != "line") BackHandler(onBack = home)
    when (tab) { "line" -> Line(nav, d, up, { tab = it }) { menu = true }; "board" -> Board(home, up); "money" -> Money(d, home, up); "goals" -> Goals(home); "work" -> WorkPlan(home); "radio" -> RadioPage(home); "trips" -> DriverTrips(home); else -> Setup(nav, d, home, up) }
    if (menu) Sheet(App.me?.s("name")?.ifEmpty { null } ?: "Yogo", { menu = false }) {
        val go = { t: String -> menu = false; tab = t }
        MenuRow("chart", T("Daromad"), som(d.o("today")!!.l("sum"))) { go("money") }; if (App.on("goals")) MenuRow("flame", T("Maqsadlar")) { go("goals") }; if (d.b("has_work")) MenuRow("check", T("Reja va faollik")) { go("work") }; if (App.on("trips") && d.s("kind") == "driver") MenuRow("road", T("Reyslar")) { go("trips") }; if (App.on("radio")) MenuRow("mic", T("Ratsiya")) { go("radio") }; if (App.on("board")) MenuRow("clock", T("Oldindan")) { go("board") }; MenuRow("gear", T("Sozlama")) { go("set") }
        MenuRow("bell", T("Bildirishnomalar"), App.me?.i("unread")?.takeIf { it > 0 }?.toString() ?: "") { menu = false; nav.go("notices") }; if (App.on("desk_chat")) MenuRow("chat", T("Dispetcher")) { menu = false; nav.go("chat/desk/${App.me?.l("id")}") }; MenuRow("shield", T("Yordam")) { menu = false; nav.go("help") }
        Row(Modifier.fillMaxWidth(), Arrangement.SpaceBetween, Alignment.CenterVertically) { Langs(); IcoBtn("moon", T("Tungi ko‘rinish"), bg = C.soft) { App.setDarkMode(!dark) } }
        Btn(T("Chiqish"), Modifier.fillMaxWidth(), "s", "out") { if (d.b("online")) App.toast = T("Avval liniyadan chiqing") else scope.act { App.logout() } }
    }
}

@Composable private fun Line(nav: Nav, d: JSONObject, up: () -> Unit, open: (String) -> Unit, menu: () -> Unit) {
    val scope = rememberCoroutineScope(); val o = d.o("offer"); val r = d.o("ride"); val x = r ?: o?.o("ride"); val on = d.b("online"); var line by remember { mutableStateOf(emptyList<P>()) }; var me by remember { mutableStateOf<Pin?>(null) }; var gps by remember { mutableStateOf("") }; var code by remember { mutableStateOf<String?>(null) }; var cancel by remember { mutableStateOf(false) }; var drop by remember { mutableStateOf(false) }
    val pic = App.carClasses().firstOrNull { it.l("id") == d.l("class_id") }?.s("code") ?: "economy"; val upload = rememberUpload { up() }
    LaunchedEffect(on) { while (true) { gps = LineService.state; LineService.last?.let { me = Pin(it.latitude, it.longitude, "me", it.bearing) }; delay(2000) } }
    val a = x?.point("from"); val b = x?.point("to"); LaunchedEffect(x?.l("id")) { line = emptyList(); if (a != null && b != null) quiet { line = App.obj("/route?a=${a.lat},${a.lng}&b=${b.lat},${b.lng}").line("line") } }
    var goals by remember { mutableStateOf(emptyList<JSONObject>()) }; LaunchedEffect(d.o("today")?.i("rides")) { if (App.on("goals")) quiet { goals = App.get("/driver/goals").rows() } }
    fun go() { scope.act { App.post("/driver/online", json("on" to !on)); up() } }
    val ask = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { if (fine()) go() else App.toast = T("Aniq joylashuvga ruxsat bering") }
    fun step(s: String, body: JSONObject = JSONObject()) { scope.act { App.post("/driver/rides/${r!!.l("id")}/$s", body); up() } }
    // Talab zonalari: bo'sh paytda har 30 soniyada yangilanadi
    val ctl = remember { MapCtl() }; var heat by remember { mutableStateOf<Heat?>(null) }; var show by remember { mutableStateOf(true) }; var zone by remember { mutableStateOf<Int?>(null) }; var way by remember { mutableStateOf<JSONObject?>(null) }; var drawn by remember { mutableStateOf(false) }; var pre by remember { mutableStateOf(emptyList<P>()) }
    val heatOn = App.on("surge"); val at = me?.let { P("", it.lat, it.lng) }
    LaunchedEffect(x == null, show, heatOn) { if (x != null) { zone = null; heat = null } else if (heatOn && show) while (true) { quiet { val h = Heat.of(App.obj("/driver/heat" + (LineService.last?.let { "?lat=${it.latitude}&lng=${it.longitude}" } ?: ""))); zone = zone?.let { z -> heat?.zones?.getOrNull(z) }?.let { o1 -> h.zones.indices.minByOrNull { mins(h.zones[it].at, o1.at) }?.takeIf { mins(h.zones[it].at, o1.at) < 12 } }; heat = h }; delay(30000) } else { zone = null; heat = null } }
    val hot = zone?.let { heat?.zones?.getOrNull(it) }; LaunchedEffect(hot?.at) { way = null; drawn = false; val a1 = at; val b1 = hot?.at; if (a1 != null && b1 != null) quiet { way = App.obj("/route?a=${a1.lat},${a1.lng}&b=${b1.lat},${b1.lng}") } }
    // Mijozgacha yo'l: taklifda va yo'lda kulrang chiziladi
    val going = x != null && x.s("status") != "started" && x.s("status") != "arrived"; LaunchedEffect(x?.l("id"), going, at != null) { pre = emptyList(); val a1 = at; if (going && a1 != null && a != null) quiet { pre = App.obj("/route?a=${a1.lat},${a1.lng}&b=${a.lat},${a.lng}").line("line") } }
    Column(Modifier.fillMaxSize()) {
        Box(Modifier.weight(1f)) { OsmMap(Modifier.fillMaxSize(), listOfNotNull(b?.let { Pin(it.lat, it.lng, "bk", label = "${x!!.i("minutes")} ${T("daqiqa")}", sub = "${km1(x.optDouble("km"))} ${T("km")}") }, a?.let { p -> if (o != null) Pin(p.lat, p.lng, "ak", label = "${at?.let { mins(it, p) } ?: Math.ceil(o.optDouble("km") / 26 * 60).toInt()} ${T("daqiqa")}", sub = "${km1(o.optDouble("km"))} ${T("km")}") else Pin(p.lat, p.lng, "ak", label = p.title) }) + cams(me) + listOfNotNull(me), if (x != null) line else if (drawn) way?.line("line").orEmpty() else emptyList(), pre, if (x != null) Triple(x.l("id"), line.size, pre.size) else if (drawn) "way$zone" else me?.let { "me" }, if (heatOn && show) 12.6 else 15.0, heat, zone, { zone = it }, ctl)
            RadarSign(Modifier.align(Alignment.TopCenter).statusBarsPadding().padding(top = 14.dp))
            Box(Modifier.statusBarsPadding().padding(14.dp).size(56.dp)) { Box(Modifier.fillMaxSize().clip(CircleShape).background(C.card).clickable(onClick = menu).semantics { contentDescription = T("Menyu") }.padding(3.dp).background(C.navy, CircleShape), Alignment.Center) { Txt(App.me?.s("name")?.take(1)?.uppercase()?.ifEmpty { "Y" } ?: "Y", size = 21.sp, w = FontWeight.SemiBold, color = Color.White) }
                if (on) Box(Modifier.align(Alignment.BottomEnd).size(20.dp).background(C.card, CircleShape).padding(2.dp).background(C.blue, CircleShape), Alignment.Center) { Box(Modifier.size(6.dp).background(Color.White, CircleShape)) }; if ((App.me?.i("unread") ?: 0) > 0) Box(Modifier.align(Alignment.TopEnd).size(14.dp).background(C.card, CircleShape).padding(2.dp).background(C.red, CircleShape)) }
            if (o == null) Column(Modifier.align(Alignment.TopEnd).statusBarsPadding().padding(top = 14.dp, end = 14.dp), Arrangement.spacedBy(12.dp), Alignment.CenterHorizontally) {
                if (heatOn && x == null) IcoBtn("bolt", T("Talab xaritasi"), bg = if (show) C.blue else C.card, tint = if (show) Color.White else C.ink) { show = !show }
                Surface(shape = RoundedCornerShape(24.dp), color = C.card, contentColor = C.ink, shadowElevation = 3.dp) { Column(Modifier.width(48.dp)) { listOf(Triple("plus", "Yaqinlashtirish", 1), Triple("minus", "Uzoqlashtirish", -1)).forEach { (i, n, z) -> if (z < 0) HorizontalDivider(color = C.line); Box(Modifier.size(48.dp).clickable(role = Role.Button) { ctl.zoom(z) }.semantics { contentDescription = T(n) }, Alignment.Center) { Ico(i) } } } }
                IcoBtn("gps", T("Mening joyim")) { me?.let { ctl.go(it.lat, it.lng) } ?: run { App.toast = T("Avval liniyaga chiqing") } } }
            if (on && x == null) Row(Modifier.align(Alignment.BottomCenter).padding(16.dp).background(C.blue, RoundedCornerShape(26.dp)).padding(start = 14.dp, end = 18.dp, top = 11.dp, bottom = 11.dp), Arrangement.spacedBy(9.dp), Alignment.CenterVertically) { CircularProgressIndicator(Modifier.size(20.dp), Color.White, 3.dp, Color(0x55FFFFFF)); Txt(T("Buyurtma qidirilmoqda"), size = 16.sp, color = Color.White, w = FontWeight.Medium) } }
        if (hot != null && x == null) Hot(hot, way, drawn, { zone = null }) { if (drawn) openUri("google.navigation:q=${hot.at.lat},${hot.at.lng}") else drawn = true }
        else Panel(Modifier.heightIn(max = 520.dp), white = x == null) {
            if (on && gps == "fake_gps") Tile(Modifier.fillMaxWidth(), C.redSoft, 12.dp) { Txt(T("Joylashuv ishonchsiz. Soxta GPS ni o‘chiring"), color = C.red) }
            if (on && !fine()) Tile(Modifier.fillMaxWidth(), C.redSoft, 12.dp, { ask.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION)) }) { Txt(T("Aniq joylashuvga ruxsat bering"), color = C.red) }
            if (o != null) Offer(o, pic) { s -> Ring.stop(); scope.act({ up() }) { App.post("/driver/offers/${o.o("ride")!!.l("id")}/$s") } }
            else if (r != null) { val st = r.s("status"); val cl = r.o("client")!!
                Card { Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { H(som(r.l("total")), size = 26.sp); Muted(T(mapOf("cash" to "Naqd olasiz", "wallet" to "Hisobdan to‘langan", "company" to "Kompaniya to‘laydi")[r.s("pay")] ?: "") + if (r.l("change_from") > 0) " · ${som(r.l("change_from"))} ${T("dan qaytim")}" else "", size = 14.sp) }; statusTag(st) }
                    Way(a!!.title, r.optJSONArray("stops").objects().map { it.s("title") }, b?.title, true); if (r.s("comment").isNotEmpty()) Tile(Modifier.fillMaxWidth(), pad = 12.dp) { Txt(r.s("comment")) } }
                Card { Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) { Act("call", cl.s("name").ifEmpty { T("Mijoz") }) { openUri("tel:${cl.s("phone")}") }; if (App.on("chat")) Act("talk", T("Yozish")) { nav.go("chat/ride/${r.l("id")}") }; val t = if (st == "started" && b != null) b else a!!; Act("gps", T("Navigator")) { openUri("google.navigation:q=${t.lat},${t.lng}") }; if (st != "started") Act("x", T("Voz kechish"), C.redSoft, C.red) { cancel = true } }
                    r.o("receiver")?.takeIf { it.s("phone").isNotEmpty() }?.let { q -> Btn("${T("Qabul qiluvchi")}: ${q.s("name")}", Modifier.fillMaxWidth(), "s", "phone") { openUri("tel:${q.s("phone")}") } }
                    if (r.s("service") == "delivery" && st == "started") Btn(T(if (r.b("has_photo")) "Surat olindi" else "Topshirish suratini olish"), Modifier.fillMaxWidth(), "s", if (r.b("has_photo")) "check" else "cam") { upload("/driver/rides/${r.l("id")}/photo", emptyMap()) }
                    Btn(T(when (st) { "accepted" -> "Yetib keldim"; "arrived" -> "Safarni boshlash"; else -> "Yakunlash" }), Modifier.fillMaxWidth(), if (st == "started") "g" else "p") { when { st == "accepted" -> step("arrived"); st == "arrived" -> if (r.b("need_pin")) code = "start" else step("start"); else -> if (r.b("need_code")) code = "done" else step("done") } } }
                d.o("next")?.let { n -> Card { Row { Txt(T("Keyingi buyurtma"), Modifier.weight(1f), 17.sp, FontWeight.SemiBold); Txt(som(n.l("total")), size = 17.sp, w = FontWeight.Bold) }; Stop(n.point("from")!!, false); Muted(T("Joriy safar tugagach o‘zi ochiladi"), size = 14.sp); Btn(T("Voz kechish"), Modifier.fillMaxWidth(), "d") { drop = true } } }
            } else {
                val t = d.o("today")!!; val goal = d.l("day_goal"); val top = d.i("hours_max").coerceAtLeast(1); val spent = d.i("line_minutes")
                Box(Modifier.align(Alignment.CenterHorizontally).size(38.dp, 4.dp).background(C.line, CircleShape))
                Row(Modifier.fillMaxWidth().padding(vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) { listOf(Triple("purse", som(t.l("sum")), "${t.i("rides")} ${T("ta safar")}"), Triple("guard", som(App.me?.l("money") ?: 0), T("Hisob"))).forEachIndexed { i, (ic, p, q) -> if (i > 0) Box(Modifier.size(1.dp, 38.dp).background(C.line))
                    Row(Modifier.weight(1f).clickable { open("money") }.padding(horizontal = 12.dp), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) { Ico(ic, 26.dp, if (i > 0) Color(0xFF6E4FD8) else C.ink); Column { Txt(p, size = 17.sp, w = FontWeight.Medium, max = 1); Txt(q, size = 14.sp, color = if (i > 0) Color(0xFF5B45C9).let { if (C.dark) Color(0xFFB3A6FF) else it } else C.ink, max = 1) } } } }
                Chips { goals.filter { it.s("state") != "past" }.forEach { g -> val t1 = g.list("tiers"); val nx = t1.firstOrNull { it.i("n") > g.i("done") } ?: t1.last()
                        Ring("flame", goalTint(g), g.i("done").toFloat() / nx.i("n"), "${g.i("done")}/${nx.i("n")}", App.name(g.o("name")!!), if (g.b("all_day")) dayName(g.s("day")) else "${g.s("from")} - ${g.s("to")}", "+${nx.l("sum")} Go") { open("goals") } }
                    Ring("flame", Color(0xFFF26A21), if (goal > 0) t.l("sum").toFloat() / goal else 0f, if (goal > 0) "${(t.l("sum") * 100 / goal).coerceIn(0, 999)}%" else "—", T("Kunlik maqsad"), if (goal > 0) som(goal) else T("Tanlanmagan"), if (goal > t.l("sum")) "+" + som(goal - t.l("sum")) else if (goal > 0) "✓" else T("Tanlash")) { open("set") }
                    Ring("moonf", Color(0xFF2E3A8C), spent / 60f / top, "${spent / 60}/$top", T("Liniyada"), "${spent / 60}:${(spent % 60).toString().padStart(2, '0')}", T("soat")) { open("money") }
                    heat?.zones?.maxByOrNull { it.x }?.let { z -> Ring("bolt", C.cyan, ((z.x - 1) / 1).toFloat(), "${z.x}x", T("Yuqori talab"), at?.let { "~${mins(it, z.at)} ${T("daqiqa")}" } ?: "${heat!!.zones.size}", if (z.plus > 0) "+" + som(z.plus) else "${z.x}x") { zone = heat!!.zones.indexOf(z); ctl.go(z.at.lat, z.at.lng, 12.5) } } }
                Btn(T(if (on) "Liniyadan chiqish" else "Liniyaga chiqish"), Modifier.fillMaxWidth().heightIn(min = 60.dp), if (on) "s" else "p") { val need = listOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION) + if (Build.VERSION.SDK_INT >= 33) listOf(Manifest.permission.POST_NOTIFICATIONS) else emptyList(); if (on || need.all { App.ctx.checkSelfPermission(it) == PackageManager.PERMISSION_GRANTED }) go() else ask.launch(need.toTypedArray()) }
            }
        }
    }
    code?.let { s -> var v by remember { mutableStateOf("") }; Sheet(T(if (s == "start") "Mijozdan safar kodini so‘rang" else "Qabul qiluvchi kodi"), { code = null }) { Field(v, T("Kod"), type = KeyboardType.Number) { v = it.filter(Char::isDigit).take(4) }; Btn(T("Tasdiqlash"), Modifier.fillMaxWidth(), enabled = v.length == 4) { code = null; step(s, json((if (s == "start") "pin" else "code") to v)) } } }
    if (cancel) Why("driver", T("Buyurtmadan voz kechasizmi?"), T("Voz kechish"), { cancel = false }) { step("cancel", json("reason" to it)) }
    val nx = d.o("next"); if (drop && nx != null) Why("driver", T("Buyurtmadan voz kechasizmi?"), T("Voz kechish"), { drop = false }) { w -> scope.act({ up() }) { App.post("/driver/rides/${nx.l("id")}/cancel", json("reason" to w)) } }
}

/** Yangi buyurtma taklifi: vaqt tugaguncha javob beriladi */
@Composable private fun Offer(o: JSONObject, pic: String, answer: (String) -> Unit) {
    val r = o.o("ride")!!; var left by remember(r.l("id")) { mutableIntStateOf(o.i("left")) }; val total = remember(r.l("id")) { o.i("left").coerceAtLeast(1) }
    Ringing(r.l("id"), o.i("left")); LaunchedEffect(r.l("id")) { while (left > 0) { delay(1000); left-- } }
    val hot = r.optDouble("surge", 1.0)
    Column(Modifier.fillMaxWidth().background(C.card)) {
        Row(Modifier.fillMaxWidth().background(C.soft).padding(16.dp)) { Column(Modifier.weight(1f), Arrangement.spacedBy(8.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) { Ico("up", 26.dp, C.go); Spacer(Modifier.width(8.dp)); Txt(som(r.l("price")), size = 24.sp, w = FontWeight.SemiBold); Txt("  ~ ${km1(r.optDouble("km"))} ${T("km")}", size = 18.sp, color = C.muted, max = 1) }
                Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(6.dp), Alignment.CenterVertically) { Txt(App.name(r.o("class")!!), size = 15.sp); if (hot > 1) Tag(T("Yuqori narx"), Color(0xFF50B82D), Color.White); Tag(T(mapOf("cash" to "Naqd", "wallet" to "Hamyon", "company" to "Kompaniya")[r.s("pay")] ?: ""), C.card) }
                if (hot > 1) Row(Modifier.background(C.greenSoft, RoundedCornerShape(8.dp)).padding(horizontal = 9.dp, vertical = 5.dp), Arrangement.spacedBy(6.dp), Alignment.CenterVertically) { Ico("flame", 16.dp, C.green); Txt("${T("Yuqori talab")}:", size = 14.sp, color = C.green); Txt("+${Math.round((hot - 1) * 100)}%", size = 14.sp, w = FontWeight.SemiBold, color = C.green) }
                Muted("${T("Sizga")} ${som(r.l("net"))}", size = 14.sp) }
            Box(Modifier.size(52.dp).clip(RoundedCornerShape(14.dp)).background(if (C.dark) C.card else Color(0xFFE1E3E7)).clickable(role = Role.Button) { answer("decline") }.semantics { contentDescription = T("Yo‘q") }, Alignment.Center) { Ico("x", 22.dp) } }
        Column(Modifier.padding(16.dp), Arrangement.spacedBy(16.dp)) { Way(r.point("from")!!.title, r.optJSONArray("stops").objects().map { it.s("title") }, r.point("to")?.title, true); if (r.s("comment").isNotEmpty()) Tile(Modifier.fillMaxWidth(), pad = 12.dp) { Txt(r.s("comment")) }
            // Tugma foni qolgan vaqtni ko'rsatadi
            Slide(T("{s}ga olaman").replace("{s}", som(r.l("price"))), T("Qabul qilish uchun suring"), Color(0xFF3F9A22), Color.White, left / total.toFloat(), Color(0xFF85888E)) { if (left > 0) answer("accept") } }
    }
}
private val TASKS = mapOf("telegram" to "Telegram kanalga a’zo bo‘ling", "instagram" to "Instagram sahifaga a’zo bo‘ling", "friends_sms" to "Do‘stlarga SMS orqali", "friends_tg" to "Do‘stlarga Telegram orqali", "drivers_sms" to "Haydovchilarga SMS orqali", "drivers_tg" to "Haydovchilarga Telegram orqali")
private fun goalTint(g: JSONObject) = if (g.b("all_day")) Color(0xFF38C8EA) else if (g.s("from") < "12:00") Color(0xFFFF4A12) else Color(0xFF2E3A8C)
/** Maqsadlar: belgilangan soatlarda n ta buyurtma uchun Yogo Go */
@Composable internal fun Goals(back: () -> Unit) {
    var all by remember { mutableStateOf<List<JSONObject>?>(null) }; var info by remember { mutableStateOf(false) }; var one by remember { mutableStateOf<JSONObject?>(null) }; val scope = rememberCoroutineScope(); var go by remember { mutableStateOf<JSONObject?>(null) }; var swap by remember { mutableStateOf(false) }; var opened by remember { mutableStateOf(setOf<String>()) }; LaunchedEffect(Unit) { scope.act { go = App.obj("/driver/go"); all = App.get("/driver/goals").rows() } }
    val time = { g: JSONObject -> if (g.b("all_day")) dayName(g.s("day")) else if (g.s("state") == "now") T("bugun {t} gacha").replace("{t}", g.s("to")) else "${g.s("from")} - ${g.s("to")}" }
    Page(T("Mening maqsadlarim"), back, plain = true) {
        Box(Modifier.fillMaxWidth().height(172.dp).clip(RoundedCornerShape(18.dp)).background(Color(0xFF0B1454))) {
            androidx.compose.foundation.Image(androidx.compose.ui.res.painterResource(R.drawable.goals), null, Modifier.fillMaxSize(), Alignment.CenterEnd, androidx.compose.ui.layout.ContentScale.Crop)
            Txt(T("Buyurtma bajaring, Yogo Go yig‘ing"), Modifier.padding(16.dp).fillMaxWidth(.62f), 20.sp, FontWeight.SemiBold, Color.White, 3)
            Row(Modifier.align(Alignment.BottomStart).padding(12.dp).clip(RoundedCornerShape(10.dp)).background(Color(0x40FFFFFF)).clickable(role = Role.Button) { info = true }.padding(horizontal = 9.dp, vertical = 7.dp), Arrangement.spacedBy(8.dp), Alignment.CenterVertically) { Box(Modifier.size(18.dp).background(Color(0xCCFFFFFF), CircleShape), Alignment.Center) { Txt("i", size = 12.sp, w = FontWeight.Bold, color = Color(0xFF24307E)) }; Txt(T("Qanday ishlaydi"), size = 15.sp, w = FontWeight.Medium, color = Color.White) } }
        go?.let { w -> val left = w.l("price") - w.l("balance")
            Card(gap = 12.dp) { Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt("Yogo Go", size = 15.sp, color = C.muted); H("${w.l("balance")} Go", size = 28.sp) }; Box(Modifier.size(52.dp).background(C.blue, CircleShape), Alignment.Center) { Txt("Go", size = 18.sp, w = FontWeight.Bold, color = Color.White) } }
                Box(Modifier.fillMaxWidth().height(6.dp).background(C.line, CircleShape)) { Box(Modifier.fillMaxHeight().fillMaxWidth((w.l("balance").toFloat() / w.l("price")).coerceIn(0f, 1f)).background(C.blue, CircleShape)) }
                if (w.s("free_until").isNotEmpty()) Txt("✓ " + T("Komissiyasiz: {t} gacha").replace("{t}", whenAt(w.s("free_until"))), size = 15.sp, color = C.green)
                Btn(if (left > 0) T("Yana {n} Go kerak").replace("{n}", "$left") else T("Komissiyasiz kunga almashtirish"), Modifier.fillMaxWidth(), enabled = left <= 0) { swap = true }; Muted(T("{n} Go = 24 soat komissiyasiz ish. Go pulga almashtirilmaydi.").replace("{n}", "${w.l("price")}")) } }
        all?.forEach { g -> val tint = goalTint(g); val ts = g.list("tiers"); val n = g.i("done")
            Card(Modifier.clickable(role = Role.Button) { one = g }, gap = 18.dp) {
                Row(verticalAlignment = Alignment.CenterVertically) { Box(Modifier.size(26.dp).background(tint, CircleShape), Alignment.Center) { Ico("flame", 17.dp, Color.White) }; Spacer(Modifier.width(10.dp)); Txt(App.name(g.o("name")!!), Modifier.weight(1f), 17.sp, max = 1); Txt(time(g), size = 16.sp, color = C.muted) }
                Row(horizontalArrangement = Arrangement.spacedBy(4.dp)) { ts.forEachIndexed { i, t -> val was = if (i > 0) ts[i - 1].i("n") else 0; val part = ((n - was).toFloat() / (t.i("n") - was)).coerceIn(0f, 1f)
                    Column(Modifier.weight(1f)) { Row(verticalAlignment = Alignment.CenterVertically) { Txt("${t.l("sum")} Go", Modifier.weight(1f, false), 16.sp, FontWeight.Medium, max = 1); if (t.b("paid")) Box(Modifier.padding(start = 5.dp).size(16.dp).background(Color(0xFF50B82D), CircleShape), Alignment.Center) { Ico("check", 11.dp, Color.White, T("Bajarildi")) } }
                        Txt(T("{n} ta buyurtma").replace("{n}", "${t.i("n")}"), size = 14.sp, max = 1); Box(Modifier.padding(top = 10.dp).fillMaxWidth().height(4.dp).background(C.line, CircleShape)) { Box(Modifier.fillMaxHeight().fillMaxWidth(part).background(tint, CircleShape)) } } } }
                Row(verticalAlignment = Alignment.CenterVertically) { Box(Modifier.heightIn(min = 26.dp).widthIn(min = 26.dp).background(tint, CircleShape).padding(horizontal = 7.dp), Alignment.Center) { Txt("$n", size = 16.sp, w = FontWeight.Medium, color = Color.White) }; Txt(" " + T("/ {n} ta buyurtma").replace("{n}", "${ts.last().i("n")}"), Modifier.weight(1f), 17.sp, FontWeight.Medium); Box(Modifier.size(28.dp).background(C.soft, CircleShape), Alignment.Center) { Ico("next", 16.dp, C.muted) } } } }
        val tasks = go?.list("tasks").orEmpty()
        if (tasks.isNotEmpty()) Card(gap = 4.dp) { H(T("Go yig‘ish"), size = 18.sp)
            tasks.forEach { x -> val id = x.s("id"); val done = x.b("done"); val sub = !x.b("daily"); val check = sub && id in opened
                Row(Modifier.fillMaxWidth().padding(vertical = 6.dp), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) { Box(Modifier.size(40.dp).background(C.soft, CircleShape), Alignment.Center) { Ico(if (sub) "bell" else if (id.endsWith("sms")) "chat" else "gps", 20.dp, C.blue) }
                    Column(Modifier.weight(1f)) { Txt(T(TASKS[id] ?: id), size = 15.sp, w = FontWeight.Medium); Txt("+${x.l("sum")} Go · " + T(if (sub) "bir marta" else "kuniga bir marta"), size = 13.sp, color = C.muted) }
                    if (done) Box(Modifier.size(28.dp).background(Color(0xFF50B82D), CircleShape), Alignment.Center) { Ico("check", 17.dp, Color.White, T("Bajarildi")) }
                    else Box(Modifier.heightIn(min = 44.dp).clip(RoundedCornerShape(12.dp)).background(if (check) C.blue else C.soft).clickable(role = Role.Button) { if (check || (openUri(x.s("url")) && !sub)) scope.act { go = App.post("/driver/go/$id") as JSONObject } else opened = opened + id }.padding(horizontal = 14.dp), Alignment.Center) { Txt(T(if (check) "Tekshirish" else if (sub) "Ochish" else "Ulashish"), size = 14.sp, w = FontWeight.Medium, color = if (check) Color.White else C.ink) } } } }
    }
    val how: @Composable () -> Unit = { Txt(T("Ko‘rsatilgan soatlarda buyurtmalarni yakunlang. Har bosqichga yetganda Go darhol beriladi.")); Txt(T("{n} Go = 24 soat komissiyasiz ish. Go pulga almashtirilmaydi.").replace("{n}", "${go?.l("price") ?: 0}")); Muted(T("Bitta mijoz bilan kuniga ko‘pi bilan 2 ta safar hisoblanadi.")) }
    if (swap) Ask(T("{n} Go evaziga 24 soat komissiyasiz ishlaysizmi?").replace("{n}", "${go?.l("price") ?: 0}"), T("Almashtirish"), { swap = false }) { scope.act { go = App.post("/driver/go/exchange") as JSONObject } }
    if (info) Sheet(T("Qanday ishlaydi"), { info = false }) { how() }
    one?.let { g -> Sheet(App.name(g.o("name")!!) + " · " + time(g), { one = null }) { g.list("tiers").forEach { KV(T("{n} ta buyurtma").replace("{n}", "${it.i("n")}"), (if (it.b("paid")) "✓ " else "+") + "${it.l("sum")} Go", true) }; how() } }
}
/** 6.79 -> 6.8, 12.3 -> 12 */
fun km1(v: Double): String = if (v >= 10) "${Math.round(v)}" else (Math.round(v * 10) / 10.0).toString().removeSuffix(".0")
/** Tanlangan talab zonasi */
@Composable private fun Hot(z: Zone, way: JSONObject?, drawn: Boolean, close: () -> Unit, go: () -> Unit) = Panel(white = true) {
    Row { Column(Modifier.weight(1f), Arrangement.spacedBy(6.dp)) { Bolt(z.x, true); Txt(T("Yuqori talab"), size = 18.sp, w = FontWeight.Medium) }; Box(Modifier.size(52.dp).clip(RoundedCornerShape(14.dp)).background(C.soft).clickable(role = Role.Button, onClick = close).semantics { contentDescription = T("Yopish") }, Alignment.Center) { Ico("x", 22.dp) } }
    Row(Modifier.padding(vertical = 6.dp), Arrangement.spacedBy(8.dp)) { Tile(Modifier.weight(1f), pad = 13.dp) { Txt(if (z.plus > 0) "+" + som(z.plus) else "+${Math.round((z.x - 1) * 100)}%", size = 17.sp, w = FontWeight.Medium); Txt(T("har buyurtmaga o‘rtacha"), size = 13.sp, max = 1) }
        Tile(Modifier.weight(1f), pad = 13.dp) { Row { Txt(way?.let { "${it.i("min")} ${T("daqiqa")}" } ?: "—", size = 17.sp, w = FontWeight.Medium); if (way != null) Txt(" • ${km1(way.optDouble("km"))} ${T("km")}", size = 17.sp, color = C.muted, max = 1) }; Txt(T("yo‘lda"), size = 13.sp) } }
    Btn(T(if (drawn) "Navigator" else "Yo‘l chizish"), Modifier.fillMaxWidth().heightIn(min = 56.dp), enabled = way != null || drawn, on = go)
}
/** Taklif ekranda turguncha musiqa chalinadi */
@Composable internal fun Ringing(id: Long, left: Int) = DisposableEffect(id) { if (left > 0) Ring.start(App.ctx, left * 1000L); onDispose { Ring.stop() } }

/** Oldindan berilgan buyurtmalar taxtasi */
@Composable internal fun Board(back: () -> Unit, up: () -> Unit) {
    var b by remember { mutableStateOf<JSONObject?>(null) }; var leave by remember { mutableLongStateOf(0) }; val scope = rememberCoroutineScope(); suspend fun load() { b = App.obj("/driver/board") }
    LaunchedEffect(Unit) { while (true) { quiet { load() }; delay(20000) } }
    Page(T("Oldindan"), back, plain = true) { listOf("mine" to "Meniki", "free" to "Bo‘sh").forEach { (k, n) -> val l = b?.list(k).orEmpty(); Card { H(T(n), size = 18.sp); if (l.isEmpty()) Muted(T("Hali yo‘q")) }
        l.forEach { r -> Card(gap = 2.dp) { Row { Txt(whenAt(r.s("at")), Modifier.weight(1f), w = FontWeight.SemiBold); Txt(som(r.l("price")), w = FontWeight.Bold) }; Stop(r.point("from")!!, false); r.point("to")?.let { Stop(it, true) }; Muted("${r.optDouble("km")} ${T("km")}"); Spacer(Modifier.height(8.dp)); if (k == "mine") Btn(T("Voz kechish"), Modifier.fillMaxWidth(), "d") { leave = r.l("id") } else Btn(T("Olaman"), Modifier.fillMaxWidth()) { scope.act { App.post("/driver/board/${r.l("id")}/take"); load(); up() } } } } } }
    if (leave > 0) Why("driver", T("Buyurtmadan voz kechasizmi?"), T("Voz kechish"), { leave = 0 }) { w -> val id = leave; scope.act { App.post("/driver/rides/$id/cancel", json("reason" to w)); load() } }
}

private val WEEK = listOf("Du", "Se", "Ch", "Pa", "Ju", "Sh", "Ya"); private val MONTHS = listOf("yanvar", "fevral", "mart", "aprel", "may", "iyun", "iyul", "avgust", "sentabr", "oktabr", "noyabr", "dekabr")
private fun date(s: String) = runCatching { java.time.LocalDate.parse(s) }.getOrNull()
internal fun dayName(s: String) = date(s)?.let { "${it.dayOfMonth} ${T(MONTHS[it.monthValue - 1])}" } ?: s
private val DAYS = listOf("Dushanba", "Seshanba", "Chorshanba", "Payshanba", "Juma", "Shanba", "Yakshanba")
internal fun bar(s: String, v: Long) = date(s)!!.let { Bar("${it.dayOfMonth}", T(WEEK[it.dayOfWeek.value - 1]), v, it.dayOfWeek.value > 5) }
/** Xizmat vaqt mintaqasidagi oxirgi n kun */
private fun lastDays(n: Int): List<String> { val t = java.time.Instant.now().plusSeconds(3600L * (App.config?.i("tz") ?: 5)).atOffset(java.time.ZoneOffset.UTC).toLocalDate(); return (n - 1 downTo 0).map { t.minusDays(it.toLong()).toString() } }
@Composable internal fun Money(d: JSONObject, back: () -> Unit, up: () -> Unit) {
    var per by remember { mutableStateOf("day") }; var day by remember { mutableStateOf("") }; var dd by remember { mutableStateOf<JSONObject?>(null) }; var e by remember { mutableStateOf<JSONObject?>(null) }; var outs by remember { mutableStateOf(emptyList<JSONObject>()) }; var plans by remember { mutableStateOf(emptyList<JSONObject>()) }; var top by remember { mutableStateOf(false) }; var out by remember { mutableStateOf(false) }; var sub by remember { mutableStateOf<JSONObject?>(null) }; var table by remember { mutableStateOf(false) }; val scope = rememberCoroutineScope()
    suspend fun load() { if (per == "day") dd = App.obj("/driver/day?day=$day"); e = App.obj("/driver/earnings?period=$per"); outs = App.get("/driver/payouts").rows(); if (App.on("driver_subs")) plans = App.get("/driver/plans").rows() }
    LaunchedEffect(per, day) { scope.act { load() } }
    Page(T("Daromad"), back, plain = true) {
        e?.let { x -> val one = per == "day"; val v = if (one) dd ?: x else x; val got = v.list("chart").associate { it.s("x") to it.l("y") }; val days = if (one) v.list("chart").map { it.s("x") } else lastDays(if (per == "week") 7 else 30); val rows = days.filter { it.length == 10 }.map { bar(it, got[it] ?: 0) }; val at = days.indexOf(v.s("day"))
            Card(gap = 14.dp) { Segment(listOf("day" to "Kun", "week" to "Hafta", "month" to "Oy"), per) { per = it }
                Column(Modifier.fillMaxWidth().padding(vertical = 8.dp), horizontalAlignment = Alignment.CenterHorizontally) { H(som(v.l("sum")), size = 32.sp); Txt((if (one && at >= 0) dayName(v.s("day")) + " · " else "") + "${v.i("rides")} ${T("ta safar")}", size = 15.sp) }
                if (rows.isNotEmpty()) { if (table) rows.forEach { KV(it.a + " " + it.b, som(it.v)) } else if (one) Bars(rows, at) { day = days[it] } else Bars(rows) }
                FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) { ((if (one && v.has("cash")) listOf("Naqd" to som(v.l("cash")), "Kartadan" to som(v.l("card")), "Choychaqa" to som(v.l("tip"))) + (if (v.l("goals") > 0) listOf("Yogo Go" to "+${v.l("goals")}") else emptyList()) else emptyList()) + listOf("Komissiya" to som(-v.l("commission")), "Hisob" to som(x.l("balance")), "Masofa" to "${v.optDouble("km").toInt()} ${T("km")}", "Vaqt" to "${v.i("minutes")} ${T("daqiqa")}")).forEach { (k, z) -> Row(Modifier.border(1.dp, C.line, RoundedCornerShape(8.dp)).padding(horizontal = 9.dp, vertical = 5.dp)) { Txt(T(k) + " ", size = 14.sp); Txt(z, size = 14.sp, w = FontWeight.SemiBold, color = if (k == "Hisob" && x.l("balance") < 0) C.red else C.ink) } }
                    Row(Modifier.clip(RoundedCornerShape(8.dp)).background(C.soft).clickable(role = Role.Button) { table = !table }.padding(horizontal = 10.dp, vertical = 6.dp)) { Txt(T(if (table) "Grafik" else "Jadval"), size = 14.sp) } }
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) { Btn(T("To‘ldirish"), Modifier.weight(1f)) { top = true }; Btn(T("Pul yechish"), Modifier.weight(1f), "s") { out = true } } }
            if (one && v.list("trips").isNotEmpty()) Card(pad = 0.dp, gap = 0.dp) { Row(Modifier.padding(16.dp)) { Txt(dayName(v.s("day")), size = 16.sp, w = FontWeight.Medium); date(v.s("day"))?.let { Txt(" · " + T(DAYS[it.dayOfWeek.value - 1]), size = 16.sp, color = C.muted) } }
                v.list("trips").forEach { t -> HorizontalDivider(color = C.line); Row(Modifier.padding(horizontal = 16.dp, vertical = 12.dp)) { Column(Modifier.weight(1f)) { Row { Txt(hm(t.s("done_at")), size = 15.sp, w = FontWeight.Medium); Txt(" · " + App.name(t.o("class")!!), size = 15.sp, color = C.muted, max = 1) }; Txt(t.point("from")!!.title + (t.point("to")?.let { " →\n" + it.title } ?: ""), Modifier.padding(top = 4.dp), 14.sp, max = 4) }; Txt(som(t.l("price")), size = 16.sp, w = FontWeight.Medium) } } }
            if (plans.isNotEmpty()) Card { H(T("Obuna") + if (d.s("sub_until").isNotEmpty()) ": ${whenAt(d.s("sub_until"))}" else "", size = 18.sp); Muted(T("Obuna vaqtida safarlardan komissiya olinmaydi")); Chips { plans.forEach { p -> Chip("${p.s("name")}, ${som(p.l("price"))}") { sub = p } } } }
            TopupAsk()
            if (outs.isNotEmpty()) Card { H(T("Pul yechish"), size = 18.sp); outs.forEach { p -> KV(som(p.l("amount")) + " · " + whenAt(p.s("at")), T(mapOf("new" to "Kutilmoqda", "paid" to "O‘tkazildi", "rejected" to "Rad etildi")[p.s("status")] ?: "")) } }
            Card { H(T("Harakatlar"), size = 18.sp); History(x.list("history")) } }
    }
    if (top) TopUp { top = false }
    if (out) Payout({ out = false }) { load() }
    sub?.let { p -> Ask("${p.s("name")}, ${som(p.l("price"))}. ${T("Obuna olinsinmi?")}", T("Tasdiqlash"), { sub = null }) { scope.act { App.post("/driver/plans/${p.l("id")}"); load(); up() } } }
}

/** Pul yechish so'rovi */
@Composable internal fun Payout(close: () -> Unit, done: suspend () -> Unit) { val scope = rememberCoroutineScope(); var a by remember { mutableStateOf("") }; var c by remember { mutableStateOf("") }
    Sheet(T("Pul yechish"), close) { Field(a, T("Summa"), type = KeyboardType.Number) { a = it.filter(Char::isDigit).take(9) }; Field(c, T("Karta raqami yoki hisob")) { c = it.take(120) }; Btn(T("Yuborish"), Modifier.fillMaxWidth(), enabled = a.isNotEmpty() && c.isNotBlank()) { scope.act { App.post("/driver/payouts", json("amount" to a.toLong(), "details" to c)); close(); done() } } } }

@Composable internal fun Setup(nav: Nav, d: JSONObject, back: () -> Unit, up: () -> Unit) {
    val scope = rememberCoroutineScope(); var goal by remember { mutableStateOf(d.l("day_goal").toString()) }; var home by remember { mutableStateOf(false) }; var ret by remember { mutableStateOf(false) }
    fun set(k: String, v: Any) { scope.act({ up() }) { App.post("/driver/profile", json(k to v)) } }
    if (home) return PlaceSearch(T("Uy"), null, { home = false }) { p -> home = false; scope.act({ up() }) { App.post("/me/places", p.json().put("kind", "home")); App.post("/driver/profile", json("home_on" to true)) } }
    Page(T("Sozlama"), back) {
        Tile(Modifier.fillMaxWidth()) { if (d.s("plate").isNotEmpty()) Plate(d.s("plate")); Txt(listOf(d.s("color"), d.s("car")).filter { it.isNotEmpty() }.joinToString(" "), w = FontWeight.SemiBold); Muted(App.me?.s("phone").orEmpty() + (App.me?.s("rating")?.takeIf { it.isNotEmpty() }?.let { " · ★ $it" } ?: "")) }
        if (d.s("kind") == "driver") { Toggle(T("Arzonroq klass buyurtmalari"), d.b("take_lower")) { set("take_lower", it) }; Toggle(T("Posilka tashish"), d.b("take_delivery")) { set("take_delivery", it) } }
        if (App.on("radar")) { var v by remember { mutableStateOf(Radar.voice(App.ctx)) }; Toggle(T("Radar ovozi"), v) { v = it; Radar.voice(App.ctx, it); if (it) Radar.speak(App.ctx, "60") } }
        Toggle(T("Uyga yo‘l-yo‘lakay"), d.b("home_on")) { if (it) home = true else set("home_on", false) }; if (App.on("driver_subs")) Toggle(T("Obunani o‘zi uzaytirish"), d.b("sub_auto")) { set("sub_auto", it) }
        Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(10.dp), Alignment.CenterVertically) { Field(goal, T("Kunlik maqsad, so‘m"), Modifier.weight(1f), KeyboardType.Number) { goal = it.filter(Char::isDigit).take(9) }; Btn(T("Saqlash")) { set("day_goal", goal.toLongOrNull() ?: 0) } }
        if (App.on("returns") && d.s("kind") == "driver") MenuRow("swap", T("Shahrimga qaytish")) { ret = true }
    }
    if (ret) ReturnSheet { ret = false }
}

/** Bo'sh qaytmaslik uchun e'lon */
@Composable private fun ReturnSheet(close: () -> Unit) {
    val cities = App.config!!.list("cities"); var a by remember { mutableLongStateOf(cities.first().l("id")) }; var b by remember { mutableLongStateOf(cities.getOrElse(1) { cities.first() }.l("id")) }; var at by remember { mutableStateOf<Date?>(null) }; var price by remember { mutableStateOf("") }; var time by remember { mutableStateOf(false) }; val scope = rememberCoroutineScope()
    Sheet(T("Shahrimga qaytish"), close) { Muted(T("Bo‘sh qaytmang: narx qo‘ying, yo‘lovchi topamiz")); Txt(T("Qayerdan")); Chips { cities.forEach { c -> Chip(c.s("name"), a == c.l("id")) { a = c.l("id") } } }; Txt(T("Qayerga")); Chips { cities.forEach { c -> Chip(c.s("name"), b == c.l("id")) { b = c.l("id") } } }
        Chip(at?.let(::local) ?: T("Vaqtni tanlash"), at != null) { time = true }; Field(price, T("Narx"), type = KeyboardType.Number) { price = it.filter(Char::isDigit).take(9) }
        Btn(T("E’lon qilish"), Modifier.fillMaxWidth(), enabled = a != b && at != null && price.isNotEmpty()) { scope.act { App.post("/driver/return", json("from_city" to a, "to_city" to b, "leave_at" to iso(at!!), "price" to price.toLong())); App.toast = T("E’lon qilindi"); close() } } }
    if (time) WhenPicker({ time = false }) { at = it }
}

/** Surib tasdiqlanadigan tugma. Ekran o'quvchi uchun oddiy bosish ham ishlaydi */
/** part: qolgan vaqt ulushi (1..0), rest: o'tib ketgan vaqt rangi */
@Composable fun Slide(s: String, sub: String = "", bg: Color = C.yellow, fg: Color = C.navy, part: Float = 1f, rest: Color = bg, on: () -> Unit) {
    val x = remember(s) { Animatable(0f) }; val scope = rememberCoroutineScope(); val den = LocalDensity.current
    BoxWithConstraints(Modifier.fillMaxWidth().height(68.dp).clip(CircleShape).background(rest)) {
        if (part > 0f) Box(Modifier.fillMaxHeight().fillMaxWidth(part.coerceAtMost(1f)).background(bg))
        val max = with(den) { (maxWidth - 68.dp).toPx() }.coerceAtLeast(1f)
        Box(Modifier.fillMaxSize().semantics(mergeDescendants = true) { role = Role.Button; onClick { on(); true } }
            .draggable(rememberDraggableState { d -> scope.launch { x.snapTo((x.value + d).coerceIn(0f, max)) } }, Orientation.Horizontal, onDragStopped = {
                if (x.value > max * .7f) { x.animateTo(max); on(); delay(700) }; x.animateTo(0f) })) {
            Column(Modifier.align(Alignment.Center).padding(start = 68.dp, end = 20.dp).alpha(1f - x.value / max), horizontalAlignment = Alignment.CenterHorizontally) {
                if (sub.isNotEmpty()) Txt(sub, size = 13.sp, color = fg, max = 1); Txt(s, size = 17.sp, w = FontWeight.SemiBold, color = fg, max = 2, align = TextAlign.Center) }
            Box(Modifier.offset { IntOffset(x.value.toInt(), 0) }.padding(4.dp).size(60.dp).background(Color.White, CircleShape), Alignment.Center) { Ico("go", 28.dp, if (bg == C.yellow) C.navy else bg) }
        }
    }
}
