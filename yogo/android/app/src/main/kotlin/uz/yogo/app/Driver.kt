package uz.yogo.app

import android.Manifest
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

private val DOC = mapOf("license" to "Haydovchilik guvohnomasi", "passport" to "Pasport", "selfie" to "Selfi", "car_reg" to "Texpasport", "insurance" to "Sug‘urta", "car_photo" to "Mashina surati")

/** Suratni 1600 px gacha kichraytirib JPEG qiladi (EXIF burilishi ham to'g'rilanadi) */
private suspend fun jpeg(u: Uri): ByteArray = withContext(Dispatchers.IO) {
    val b = if (Build.VERSION.SDK_INT >= 28) ImageDecoder.decodeBitmap(ImageDecoder.createSource(App.ctx.contentResolver, u)) { d, i, _ -> d.allocator = ImageDecoder.ALLOCATOR_SOFTWARE; val k = maxOf(i.size.width, i.size.height) / 1600f; if (k > 1) d.setTargetSize((i.size.width / k).toInt().coerceAtLeast(1), (i.size.height / k).toInt().coerceAtLeast(1)) }
    else App.ctx.contentResolver.openInputStream(u)!!.use { BitmapFactory.decodeStream(it, null, BitmapFactory.Options().apply { inSampleSize = 2 })!! }
    ByteArrayOutputStream().also { b.compress(Bitmap.CompressFormat.JPEG, 85, it) }.toByteArray()
}
/** Surat tanlash va yuborish */
@Composable private fun rememberUpload(done: suspend () -> Unit): (String, Map<String, String>) -> Unit {
    val scope = rememberCoroutineScope(); var job by remember { mutableStateOf<Pair<String, Map<String, String>>?>(null) }
    val pick = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { u -> val j = job; if (u != null && j != null) scope.act { val b = try { jpeg(u) } catch (_: java.io.IOException) { throw ApiException("file", T("Surat ochilmadi")) }; withContext(Dispatchers.IO) { App.api.upload(j.first, b, j.second) }; done() } }
    return { p, f -> job = p to f; pick.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)) }
}

@Composable fun DriverScreens(nav: Nav) {
    var d by remember { mutableStateOf<JSONObject?>(null) }; var err by remember { mutableStateOf("") }; val scope = rememberCoroutineScope()
    suspend fun load() { try { d = App.obj("/driver"); App.me = d!!.o("me"); err = "" } catch (e: ApiException) { if (e.code == "not_driver") err = e.message ?: ""; throw e } }
    val up: () -> Unit = { scope.act { load() } }
    LaunchedEffect(Unit) { up(); while (true) { delay(5000); quiet { load() } } }
    LaunchedEffect(Unit) { App.events.collect { (e, x) -> if (e == "offer" || e == "ride") quiet { load() } else if (e == "message" && !nav.top.startsWith("chat")) App.toast = T("Xabar") + ": " + x.s("text") } }
    // Liniyada bo'lsa xizmat ishlab turadi: ilova yopilsa ham joylashuv ketadi
    val line = d?.b("online") == true; LaunchedEffect(line, d == null) { if (d != null) { if (line) { if (fine()) LineService.start(App.ctx) } else LineService.stop(App.ctx) } }
    val v = d; val p = nav.top.split("/")
    when {
        err.isNotEmpty() -> Page("Yogo") { Txt(err); Btn(T("Chiqish"), Modifier.fillMaxWidth(), "s") { scope.act { App.logout() } } }
        v == null -> Box(Modifier.fillMaxSize(), Alignment.Center) { CircularProgressIndicator(color = C.blue) }
        p[0] == "chat" -> ChatPage("${p[1]}/${p[2]}", nav::back)
        p[0] == "help" -> Help(nav)
        p[0] == "notices" -> Notices(nav)
        v.s("status") == "approved" -> Work(nav, v, up)
        v.s("status") in listOf("draft", "rejected") -> Join(v) { load() }
        else -> Page(T(if (v.s("status") == "pending") "Ariza tekshirilmoqda" else "Hisob bloklangan"), tools = { Langs() }) { Car(if (v.s("kind") == "courier") "scooter" else "economy", Modifier.fillMaxWidth().height(180.dp)); Tile(Modifier.fillMaxWidth()) { Txt(if (v.s("status") == "pending") T("Ma’lumotlaringiz xodimlarda. Javob bildirishnomada keladi.") else v.s("reject_reason").ifEmpty { T("Yordam xizmatiga yozing.") }) }; Btn(T("Yordam"), Modifier.fillMaxWidth(), "s", "chat") { nav.go("help") }; Btn(T("Chiqish"), Modifier.fillMaxWidth(), "s", "out") { scope.act { App.logout() } } }
    }
}

/** Ariza: ism, mashina yoki transport, hujjatlar */
@Composable private fun Join(d: JSONObject, reload: suspend () -> Unit) {
    val scope = rememberCoroutineScope(); val co = d.s("kind") == "courier"; val docs = d.list("docs"); val ready = docs.count { it.s("status") in listOf("pending", "ok") }; val set = if (co) d.l("class_id") > 0 else d.s("plate").isNotEmpty()
    var name by remember { mutableStateOf(App.me?.s("name").orEmpty()) }; var car by remember { mutableStateOf(d.s("car")) }; var color by remember { mutableStateOf(d.s("color")) }; var plate by remember { mutableStateOf(d.s("plate")) }; var year by remember { mutableStateOf(d.s("year")) }; var cls by remember { mutableLongStateOf(d.l("class_id").takeIf { it > 0 } ?: App.classes("taxi").first().l("id")) }; var tr by remember { mutableStateOf(d.s("transport").ifEmpty { "foot" }) }; var date by remember { mutableStateOf("") }
    val upload = rememberUpload(reload)
    Page(T(if (co) "Kuryer bo‘ling" else "Haydovchi bo‘ling"), tools = { Langs() }) {
        LinearProgressIndicator({ ((if (set) 1 else 0) + ready) / (docs.size + 1f) }, Modifier.fillMaxWidth(), C.blue, C.soft); if (d.s("reject_reason").isNotEmpty()) Tile(Modifier.fillMaxWidth(), C.redSoft) { Txt(d.s("reject_reason"), color = C.red) }
        H("1. " + T(if (co) "Transport" else "Mashina"), size = 19.sp); Field(name, T("Ismi")) { name = it.take(80) }
        if (co) App.config!!.list("transports").filter { it.s("code") != "car" }.forEach { t -> Tile(Modifier.fillMaxWidth(), if (tr == t.s("code")) C.softOn else C.soft, 10.dp, { tr = t.s("code") }) { Row(verticalAlignment = Alignment.CenterVertically) { Car(t.s("code"), Modifier.size(84.dp, 50.dp)); Spacer(Modifier.width(12.dp)); Column { Txt(App.name(t), w = FontWeight.SemiBold); Muted("${t.s("max_km")} ${T("km")}") } } } }
        else { Field(car, T("Marka va model")) { car = it.take(80) }; Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) { Field(color, T("Rangi"), Modifier.weight(1f)) { color = it.take(30) }; Field(year, T("Yili"), Modifier.weight(1f), KeyboardType.Number) { year = it.filter(Char::isDigit).take(4) } }; Field(plate, T("Davlat raqami") + " (01A123BC)") { plate = it.uppercase().take(12) }; Chips { App.classes("taxi").forEach { c -> Chip(App.name(c), cls == c.l("id")) { cls = c.l("id") } } } }
        Btn(T("Saqlash"), Modifier.fillMaxWidth(), if (set) "s" else "p", enabled = name.isNotBlank() && (co || (car.isNotBlank() && color.isNotBlank() && plate.isNotBlank() && year.length == 4))) { scope.act { App.me = App.call("PATCH", "/me", json("name" to name)) as JSONObject; App.post("/driver/profile", if (co) json("transport" to tr) else json("car" to car, "color" to color, "plate" to plate, "year" to year, "class_id" to cls)); reload(); App.toast = T("Saqlandi") } }
        H("2. " + T("Hujjatlar"), size = 19.sp)
        docs.forEach { x -> val k = x.s("kind"); val ok = x.s("status") in listOf("pending", "ok"); Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt(T(DOC[k] ?: k), w = FontWeight.Medium); if (x.s("reason").isNotEmpty()) Txt(x.s("reason"), size = 13.sp, color = C.red) }; Btn(T(when (x.s("status")) { "none" -> "Yuklash"; "rejected" -> "Qayta yuklash"; else -> "Yuklandi" }), kind = if (ok) "s" else "p", icon = if (ok) "check" else "cam") { if (k == "license" || k == "insurance") date = k else upload("/driver/documents", mapOf("kind" to k)) } } }
        Btn(T("Tekshiruvga yuborish"), Modifier.fillMaxWidth(), enabled = set && ready == docs.size) { scope.act { App.post("/driver/apply"); reload() } }
        Btn(T("Chiqish"), Modifier.fillMaxWidth(), "s", "out") { scope.act { App.logout() } }
    }
    if (date.isNotEmpty()) DocDate({ date = "" }) { val k = date; date = ""; upload("/driver/documents", mapOf("kind" to k, "expires_on" to it)) }
}
@OptIn(ExperimentalMaterial3Api::class)
@Composable private fun DocDate(close: () -> Unit, pick: (String) -> Unit) { val s = rememberDatePickerState(); DatePickerDialog(close, { TextButton({ pick(java.time.Instant.ofEpochMilli(s.selectedDateMillis!!).toString().take(10)) }, enabled = s.selectedDateMillis != null) { Text(T("Suratni tanlash")) } }) { DatePicker(s, title = { Txt(T("Amal qilish muddati"), Modifier.padding(24.dp, 16.dp)) }) } }

private fun fine() = App.ctx.checkSelfPermission(Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED

@Composable private fun Work(nav: Nav, d: JSONObject, up: () -> Unit) {
    var tab by remember { mutableStateOf("line") }; var menu by remember { mutableStateOf(false) }; val offer = d.o("offer") != null; val home = { tab = "line" }; val dark = C.dark; val scope = rememberCoroutineScope()
    LaunchedEffect(offer) { if (offer) { tab = "line"; menu = false } }
    if (tab != "line") BackHandler(onBack = home)
    when (tab) { "line" -> Line(nav, d, up) { menu = true }; "board" -> Board(home, up); "money" -> Money(d, home, up); else -> Setup(nav, d, home, up) }
    if (menu) Sheet(App.me?.s("name")?.ifEmpty { null } ?: "Yogo", { menu = false }) {
        val go = { t: String -> menu = false; tab = t }
        MenuRow("chart", T("Daromad"), som(d.o("today")!!.l("sum"))) { go("money") }; if (App.on("board")) MenuRow("clock", T("Oldindan")) { go("board") }; MenuRow("gear", T("Sozlama")) { go("set") }
        MenuRow("bell", T("Bildirishnomalar"), App.me?.i("unread")?.takeIf { it > 0 }?.toString() ?: "") { menu = false; nav.go("notices") }; if (App.on("desk_chat")) MenuRow("chat", T("Dispetcher")) { menu = false; nav.go("chat/desk/${App.me?.l("id")}") }; MenuRow("shield", T("Yordam")) { menu = false; nav.go("help") }
        Row(Modifier.fillMaxWidth(), Arrangement.SpaceBetween, Alignment.CenterVertically) { Langs(); IcoBtn("moon", T("Tungi ko‘rinish"), bg = C.soft) { App.setDarkMode(!dark) } }
        Btn(T("Chiqish"), Modifier.fillMaxWidth(), "s", "out") { if (d.b("online")) App.toast = T("Avval liniyadan chiqing") else scope.act { App.logout() } }
    }
}

@Composable private fun Line(nav: Nav, d: JSONObject, up: () -> Unit, menu: () -> Unit) {
    val scope = rememberCoroutineScope(); val o = d.o("offer"); val r = d.o("ride"); val x = r ?: o?.o("ride"); val on = d.b("online"); var line by remember { mutableStateOf(emptyList<P>()) }; var me by remember { mutableStateOf<Pin?>(null) }; var gps by remember { mutableStateOf("") }; var code by remember { mutableStateOf<String?>(null) }; var cancel by remember { mutableStateOf(false) }
    val pic = if (d.s("kind") == "courier") d.s("transport") else App.classes("taxi").firstOrNull { it.l("id") == d.l("class_id") }?.s("code") ?: "economy"; val upload = rememberUpload { up() }
    LaunchedEffect(on) { while (true) { gps = LineService.state; LineService.last?.let { me = Pin(it.latitude, it.longitude, if (d.s("kind") == "courier") "t-moto" else if (pic == "business" || pic == "premier") "t-black" else if (pic == "minivan") "t-van" else "t-taxi", it.bearing) }; delay(2000) } }
    val a = x?.point("from"); val b = x?.point("to"); LaunchedEffect(x?.l("id")) { line = emptyList(); if (a != null && b != null) quiet { line = App.obj("/route?a=${a.lat},${a.lng}&b=${b.lat},${b.lng}").line("line") } }
    fun go() { scope.act { App.post("/driver/online", json("on" to !on)); up() } }
    val ask = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { if (fine()) go() else App.toast = T("Aniq joylashuvga ruxsat bering") }
    fun step(s: String, body: JSONObject = JSONObject()) { scope.act { App.post("/driver/rides/${r!!.l("id")}/$s", body); up() } }
    Column(Modifier.fillMaxSize()) {
        Box(Modifier.weight(1f)) { OsmMap(Modifier.fillMaxSize(), listOfNotNull(a?.let { Pin(it.lat, it.lng, "a", label = if (o != null) "${o.optDouble("km")} ${T("km")}" else it.title, sub = if (o != null) T("Mijozgacha") else "") }, b?.let { Pin(it.lat, it.lng, "b", label = "${x!!.i("minutes")} ${T("daqiqa")}", sub = "${x.optDouble("km")} ${T("km")}") }, me), line, if (x != null) Triple(x.l("id"), line.size, 0) else me?.let { "me" })
            Box(Modifier.statusBarsPadding().padding(14.dp).size(52.dp)) { Box(Modifier.fillMaxSize().clip(CircleShape).background(C.card).clickable(onClick = menu).semantics { contentDescription = T("Menyu") }.padding(3.dp).background(C.blue, CircleShape), Alignment.Center) { Txt(App.me?.s("name")?.take(1)?.uppercase()?.ifEmpty { "Y" } ?: "Y", size = 20.sp, w = FontWeight.Bold, color = Color.White) }; if ((App.me?.i("unread") ?: 0) > 0) Box(Modifier.align(Alignment.TopEnd).size(14.dp).background(C.card, CircleShape).padding(2.dp).background(C.red, CircleShape)) }
            if (on && x == null) Row(Modifier.align(Alignment.BottomCenter).padding(16.dp).background(C.blue, RoundedCornerShape(26.dp)).padding(horizontal = 18.dp, vertical = 12.dp), Arrangement.spacedBy(10.dp), Alignment.CenterVertically) { CircularProgressIndicator(Modifier.size(18.dp), Color.White, 2.dp, Color(0x55FFFFFF)); Txt(T("Buyurtma qidirilmoqda"), color = Color.White, w = FontWeight.SemiBold) } }
        Panel(Modifier.heightIn(max = 520.dp)) {
            if (on && gps == "fake_gps") Tile(Modifier.fillMaxWidth(), C.redSoft, 12.dp) { Txt(T("Joylashuv ishonchsiz. Soxta GPS ni o‘chiring"), color = C.red) }
            if (on && !fine()) Tile(Modifier.fillMaxWidth(), C.redSoft, 12.dp, { ask.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION)) }) { Txt(T("Aniq joylashuvga ruxsat bering"), color = C.red) }
            if (o != null) Offer(o, pic) { s -> scope.act({ up() }) { App.post("/driver/offers/${o.o("ride")!!.l("id")}/$s") } }
            else if (r != null) { val st = r.s("status"); val cl = r.o("client")!!
                Card { Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { H(som(r.l("total")), size = 26.sp); Muted(T(mapOf("cash" to "Naqd olasiz", "wallet" to "Hisobdan to‘langan", "company" to "Kompaniya to‘laydi")[r.s("pay")] ?: "") + if (r.l("change_from") > 0) " · ${som(r.l("change_from"))} ${T("dan qaytim")}" else "", size = 14.sp) }; statusTag(st) }
                    Column { Stop(a!!, false); r.optJSONArray("stops").objects().forEach { Stop(P(it.s("title"), 0.0, 0.0), false) }; if (b != null) Stop(b, true) }; if (r.s("comment").isNotEmpty()) Tile(Modifier.fillMaxWidth(), pad = 12.dp) { Txt(r.s("comment")) } }
                Card { Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) { Act("phone", cl.s("name").ifEmpty { T("Mijoz") }) { openUri("tel:${cl.s("phone")}") }; if (App.on("chat")) Act("chat", T("Yozish")) { nav.go("chat/ride/${r.l("id")}") }; val t = if (st == "started" && b != null) b else a!!; Act("map", T("Navigator")) { openUri("google.navigation:q=${t.lat},${t.lng}") }; if (st != "started") Act("x", T("Voz kechish"), C.redSoft, C.red) { cancel = true } }
                    r.o("receiver")?.takeIf { it.s("phone").isNotEmpty() }?.let { q -> Btn("${T("Qabul qiluvchi")}: ${q.s("name")}", Modifier.fillMaxWidth(), "s", "phone") { openUri("tel:${q.s("phone")}") } }
                    if (r.s("service") == "delivery" && st == "started") Btn(T(if (r.b("has_photo")) "Surat olindi" else "Topshirish suratini olish"), Modifier.fillMaxWidth(), "s", if (r.b("has_photo")) "check" else "cam") { upload("/driver/rides/${r.l("id")}/photo", emptyMap()) }
                    Btn(T(when (st) { "accepted" -> "Yetib keldim"; "arrived" -> "Safarni boshlash"; else -> "Yakunlash" }), Modifier.fillMaxWidth(), if (st == "started") "g" else "p") { when { st == "accepted" -> step("arrived"); st == "arrived" -> if (r.b("need_pin")) code = "start" else step("start"); else -> if (r.b("need_code")) code = "done" else step("done") } } }
            } else {
                Card { val t = d.o("today")!!; Row(verticalAlignment = Alignment.CenterVertically) { Ico("wallet", 26.dp); Column(Modifier.weight(1f).padding(horizontal = 12.dp)) { H(som(t.l("sum")), size = 24.sp); Muted("${T("Bugun")}, ${t.i("rides")} ${T("ta safar")}", size = 14.sp) }; Car(pic, Modifier.size(120.dp, 66.dp)) }
                    val goal = d.l("day_goal"); if (goal > 0) { Row { Muted(T("Kunlik maqsad"), Modifier.weight(1f)); Muted(som(goal)) }; LinearProgressIndicator({ (t.l("sum").toFloat() / goal).coerceIn(0f, 1f) }, Modifier.fillMaxWidth(), Color(0xFFF26A21), C.soft) } }
                Card { Btn(T(if (on) "Liniyadan chiqish" else "Liniyaga chiqish"), Modifier.fillMaxWidth().heightIn(min = 60.dp), if (on) "s" else "p") { val need = listOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION) + if (Build.VERSION.SDK_INT >= 33) listOf(Manifest.permission.POST_NOTIFICATIONS) else emptyList(); if (on || need.all { App.ctx.checkSelfPermission(it) == PackageManager.PERMISSION_GRANTED }) go() else ask.launch(need.toTypedArray()) } }
            }
        }
    }
    code?.let { s -> var v by remember { mutableStateOf("") }; Sheet(T(if (s == "start") "Mijozdan safar kodini so‘rang" else "Qabul qiluvchi kodi"), { code = null }) { Field(v, T("Kod"), type = KeyboardType.Number) { v = it.filter(Char::isDigit).take(4) }; Btn(T("Tasdiqlash"), Modifier.fillMaxWidth(), enabled = v.length == 4) { code = null; step(s, json((if (s == "start") "pin" else "code") to v)) } } }
    if (cancel) Ask(T("Buyurtmadan voz kechasizmi?"), T("Voz kechish"), { cancel = false }, true) { step("cancel") }
}

/** Yangi buyurtma taklifi: vaqt tugaguncha javob beriladi */
@Composable private fun Offer(o: JSONObject, pic: String, answer: (String) -> Unit) {
    val r = o.o("ride")!!; var left by remember(r.l("id")) { mutableIntStateOf(o.i("left")) }; val total = remember(r.l("id")) { o.i("left").coerceAtLeast(1) }
    LaunchedEffect(r.l("id")) { buzz(); while (left > 0) { delay(1000); left-- } }
    Card { Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { H(som(r.l("price")), size = 26.sp); Muted("${T("Sizga")} ${som(r.l("net"))} · ${r.optDouble("km")} ${T("km")}", size = 14.sp) }; Car(pic, Modifier.size(84.dp, 48.dp)); IcoBtn("x", T("Yo‘q"), bg = C.soft) { answer("decline") } }
        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) { Tag(App.name(r.o("class")!!), C.go, Color.White); Tag(T(mapOf("cash" to "Naqd", "wallet" to "Hamyon", "company" to "Kompaniya")[r.s("pay")] ?: ""), C.greenSoft, C.green); if (r.optDouble("surge", 1.0) > 1) Tag("⚡ ${r.optDouble("surge")}x", C.blue, Color.White) } }
    Card(gap = 0.dp) { Stop(r.point("from")!!, false); r.point("to")?.let { Stop(it, true) }; if (r.s("comment").isNotEmpty()) Tile(Modifier.fillMaxWidth().padding(top = 8.dp), pad = 12.dp) { Txt(r.s("comment")) } }
    // Tugma foni qolgan vaqtni ko'rsatadi
    Box(Modifier.fillMaxWidth().height(62.dp).clip(RoundedCornerShape(16.dp)).background(Color(0xFF6B7078)).clickable(left > 0) { answer("accept") }) { Box(Modifier.fillMaxHeight().fillMaxWidth((left / total.toFloat()).coerceIn(0f, 1f)).background(C.go)); Txt("${T("Olaman")} · $left s", Modifier.align(Alignment.Center), 18.sp, FontWeight.Bold, Color.White) }
}
private fun buzz() { runCatching { android.media.RingtoneManager.getRingtone(App.ctx, android.media.RingtoneManager.getDefaultUri(android.media.RingtoneManager.TYPE_NOTIFICATION))?.play() } }

/** Oldindan berilgan buyurtmalar taxtasi */
@Composable private fun Board(back: () -> Unit, up: () -> Unit) {
    var b by remember { mutableStateOf<JSONObject?>(null) }; var leave by remember { mutableLongStateOf(0) }; val scope = rememberCoroutineScope(); suspend fun load() { b = App.obj("/driver/board") }
    LaunchedEffect(Unit) { while (true) { quiet { load() }; delay(20000) } }
    Page(T("Oldindan"), back, plain = true) { listOf("mine" to "Meniki", "free" to "Bo‘sh").forEach { (k, n) -> val l = b?.list(k).orEmpty(); Card { H(T(n), size = 18.sp); if (l.isEmpty()) Muted(T("Hali yo‘q")) }
        l.forEach { r -> Card(gap = 2.dp) { Row { Txt(whenAt(r.s("at")), Modifier.weight(1f), w = FontWeight.SemiBold); Txt(som(r.l("price")), w = FontWeight.Bold) }; Stop(r.point("from")!!, false); r.point("to")?.let { Stop(it, true) }; Muted("${r.optDouble("km")} ${T("km")}"); Spacer(Modifier.height(8.dp)); if (k == "mine") Btn(T("Voz kechish"), Modifier.fillMaxWidth(), "d") { leave = r.l("id") } else Btn(T("Olaman"), Modifier.fillMaxWidth()) { scope.act { App.post("/driver/board/${r.l("id")}/take"); load(); up() } } } } } }
    if (leave > 0) Ask(T("Buyurtmadan voz kechasizmi?"), T("Voz kechish"), { leave = 0 }, true) { val id = leave; scope.act { App.post("/driver/rides/$id/cancel"); load() } }
}

@Composable private fun Money(d: JSONObject, back: () -> Unit, up: () -> Unit) {
    var per by remember { mutableStateOf("week") }; var e by remember { mutableStateOf<JSONObject?>(null) }; var outs by remember { mutableStateOf(emptyList<JSONObject>()) }; var plans by remember { mutableStateOf(emptyList<JSONObject>()) }; var top by remember { mutableStateOf(false) }; var out by remember { mutableStateOf(false) }; var sub by remember { mutableStateOf<JSONObject?>(null) }; var table by remember { mutableStateOf(false) }; val scope = rememberCoroutineScope()
    suspend fun load() { e = App.obj("/driver/earnings?period=$per"); outs = App.get("/driver/payouts").rows(); if (App.on("driver_subs")) plans = App.get("/driver/plans").rows() }
    LaunchedEffect(per) { scope.act { load() } }
    Page(T("Daromad"), back, plain = true) {
        e?.let { x -> val rows = x.list("chart").map { (if (per == "day") it.s("x").padStart(2, '0') + ":00" else it.s("x").drop(5).split("-").reversed().joinToString(".")) to it.l("y") }
            Card { Segment(listOf("day" to "Bugun", "week" to "Hafta", "month" to "Oy"), per) { per = it }
                Column(Modifier.fillMaxWidth().padding(vertical = 8.dp), horizontalAlignment = Alignment.CenterHorizontally) { H(som(x.l("sum")), size = 34.sp); Muted("${x.i("rides")} ${T("ta safar")}", size = 15.sp) }
                if (rows.isNotEmpty()) { if (table) rows.forEach { KV(it.first, som(it.second)) } else Bars(rows); Chip(T(if (table) "Grafik" else "Jadval"), m = Modifier.align(Alignment.End)) { table = !table } }
                FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) { listOf("Komissiya" to som(-x.l("commission")), "Hisob" to som(x.l("balance")), "Masofa" to "${x.optDouble("km").toInt()} ${T("km")}", "Vaqt" to "${x.i("minutes")} ${T("daqiqa")}").forEach { (k, v) -> Row(Modifier.background(C.soft, RoundedCornerShape(10.dp)).padding(horizontal = 10.dp, vertical = 7.dp)) { Muted(T(k) + " ", size = 14.sp); Txt(v, size = 14.sp, w = FontWeight.SemiBold, color = if (k == "Hisob" && x.l("balance") < 0) C.red else C.ink) } } }
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) { Btn(T("To‘ldirish"), Modifier.weight(1f)) { top = true }; Btn(T("Pul yechish"), Modifier.weight(1f), "s") { out = true } } }
            if (plans.isNotEmpty()) Card { H(T("Obuna") + if (d.s("sub_until").isNotEmpty()) ": ${whenAt(d.s("sub_until"))}" else "", size = 18.sp); Muted(T("Obuna vaqtida safarlardan komissiya olinmaydi")); Chips { plans.forEach { p -> Chip("${p.s("name")}, ${som(p.l("price"))}") { sub = p } } } }
            if (outs.isNotEmpty()) Card { H(T("Pul yechish"), size = 18.sp); outs.forEach { p -> KV(som(p.l("amount")) + " · " + whenAt(p.s("at")), T(mapOf("new" to "Kutilmoqda", "paid" to "O‘tkazildi", "rejected" to "Rad etildi")[p.s("status")] ?: "")) } }
            Card { H(T("Harakatlar"), size = 18.sp); History(x.list("history")) } }
    }
    if (top) TopUp { top = false }
    if (out) { var a by remember { mutableStateOf("") }; var c by remember { mutableStateOf("") }; Sheet(T("Pul yechish"), { out = false }) { Field(a, T("Summa"), type = KeyboardType.Number) { a = it.filter(Char::isDigit).take(9) }; Field(c, T("Karta raqami yoki hisob")) { c = it.take(120) }; Btn(T("Yuborish"), Modifier.fillMaxWidth(), enabled = a.isNotEmpty() && c.isNotBlank()) { scope.act { App.post("/driver/payouts", json("amount" to a.toLong(), "details" to c)); out = false; load() } } } }
    sub?.let { p -> Ask("${p.s("name")}, ${som(p.l("price"))}. ${T("Obuna olinsinmi?")}", T("Tasdiqlash"), { sub = null }) { scope.act { App.post("/driver/plans/${p.l("id")}"); load(); up() } } }
}

@Composable private fun Setup(nav: Nav, d: JSONObject, back: () -> Unit, up: () -> Unit) {
    val scope = rememberCoroutineScope(); var goal by remember { mutableStateOf(d.l("day_goal").toString()) }; var home by remember { mutableStateOf(false) }; var ret by remember { mutableStateOf(false) }
    fun set(k: String, v: Any) { scope.act({ up() }) { App.post("/driver/profile", json(k to v)) } }
    if (home) return PlaceSearch(T("Uy"), null, { home = false }) { p -> home = false; scope.act({ up() }) { App.post("/me/places", p.json().put("kind", "home")); App.post("/driver/profile", json("home_on" to true)) } }
    Page(T("Sozlama"), back) {
        Tile(Modifier.fillMaxWidth()) { if (d.s("plate").isNotEmpty()) Plate(d.s("plate")); Txt(listOf(d.s("color"), d.s("car")).filter { it.isNotEmpty() }.joinToString(" ").ifEmpty { App.config!!.list("transports").firstOrNull { it.s("code") == d.s("transport") }?.let(App::name) ?: "" }, w = FontWeight.SemiBold); Muted(App.me?.s("phone").orEmpty() + (App.me?.s("rating")?.takeIf { it.isNotEmpty() }?.let { " · ★ $it" } ?: "")) }
        if (d.s("kind") == "driver") { Toggle(T("Arzonroq klass buyurtmalari"), d.b("take_lower")) { set("take_lower", it) }; Toggle(T("Posilka tashish"), d.b("take_delivery")) { set("take_delivery", it) } }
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
