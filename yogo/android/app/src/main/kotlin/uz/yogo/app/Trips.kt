package uz.yogo.app

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.*
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.rememberDatePickerState
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.delay
import uz.yogo.core.ApiException
import org.json.JSONObject
import java.time.LocalDate
import java.util.Date

// Shaharlararo reyslar: mijoz o'rindiq yoki posilka joyini oladi, haydovchi reys ochib yo'lovchi yig'adi
private val SIZES = listOf("small" to "Kichik", "medium" to "O‘rta", "big" to "Katta")
private val STATES = mapOf("wait" to "Mashina kutmoqda", "booked" to "Joy band", "in" to "Mashinada", "done" to "Yetib keldi", "cancelled" to "Bekor qilingan", "open" to "Ochiq", "gone" to "Yo‘lda")
@Composable private fun State(s: String) = Tag(T(STATES[s] ?: s), if (s == "cancelled") C.soft else if (s == "wait" || s == "gone") Color(0xFFFFE9C7) else C.softOn, if (s == "wait" || s == "gone") Color(0xFF7A4A00) else C.ink)
private fun what(b: JSONObject) = when (b.s("kind")) { "seat" -> "${b.i("seats")} ${T("o‘rindiq")}" + if (b.b("front")) " (${T("oldingi")})" else ""; "car" -> T("Butun mashina"); else -> "${T("Posilka")}: ${T(SIZES.firstOrNull { it.first == b.s("size") }?.second ?: "")}" }
private fun carOf(d: JSONObject) = listOf(d.s("color"), d.s("car")).filter { it.isNotEmpty() }.joinToString(" ")
private fun way(x: JSONObject) = "${x.s("from")} → ${x.s("to")}"
private fun today(n: Long = 0) = LocalDate.now().plusDays(n).toString()
@Composable private fun Count(v: Int, max: Int, on: (Int) -> Unit) = Row(verticalAlignment = Alignment.CenterVertically) { Btn("−", kind = "s", enabled = v > 1) { on(v - 1) }; Txt("$v", Modifier.padding(horizontal = 16.dp), 18.sp, FontWeight.SemiBold); Btn("+", kind = "s", enabled = v < max) { on(v + 1) } }
@OptIn(ExperimentalMaterial3Api::class)
@Composable private fun DayPicker(close: () -> Unit, pick: (String) -> Unit) { val s = rememberDatePickerState(System.currentTimeMillis()); DatePickerDialog(close, { TextButton({ pick(java.time.Instant.ofEpochMilli(s.selectedDateMillis!!).toString().take(10)); close() }, enabled = s.selectedDateMillis != null) { Text(T("Saqlash")) } }) { DatePicker(s) } }

@Composable fun Trips(nav: Nav) {
    var lines by remember { mutableStateOf<List<JSONObject>?>(null) }; var a by remember { mutableLongStateOf(0) }; var b by remember { mutableLongStateOf(0) }; var day by remember { mutableStateOf(today()) }; var list by remember { mutableStateOf<List<JSONObject>?>(null) }; var mine by remember { mutableStateOf(emptyList<JSONObject>()) }
    var side by remember { mutableStateOf("") }; var cal by remember { mutableStateOf(false) }; var book by remember { mutableStateOf<Pair<JSONObject, JSONObject?>?>(null) }; var drop by remember { mutableLongStateOf(0) }; val scope = rememberCoroutineScope()
    suspend fun own() { mine = App.get("/trips/mine").rows().filter { it.s("status") in listOf("wait", "booked", "in") } }
    suspend fun find() { if (a > 0 && b > 0) list = App.get("/trips?from=$a&to=$b&day=$day").rows() }
    LaunchedEffect(Unit) { scope.act { val l = App.get("/trips/lines").rows(); l.firstOrNull()?.let { a = it.l("from_city"); b = it.l("to_city") }; lines = l; own() }; while (true) { delay(20000); quiet { own() } } }
    LaunchedEffect(Unit) { App.events.collect { if (it.first == "trip") quiet { own(); find() } } }
    LaunchedEffect(a, b, day) { list = null; scope.act { find() } }
    val l = lines.orEmpty(); val name = l.flatMap { listOf(it.l("from_city") to it.s("from"), it.l("to_city") to it.s("to")) }.toMap()
    book?.let { (line, trip) -> BackHandler { book = null }; return BookTrip(line, trip, day, { book = null }) { book = null; scope.act { own(); find(); App.refresh() } } }
    Page(T("Shaharlararo reyslar"), nav::back, plain = true) {
        mine.forEach { x -> Card { Row(verticalAlignment = Alignment.CenterVertically) { H(way(x), Modifier.weight(1f), 17.sp); State(x.s("status")) }
            Row { Column(Modifier.weight(1f)) { Txt(whenAt(x.s("leave_at"))); Muted(what(x)) }; Txt(som(x.l("price")), w = FontWeight.SemiBold) }
            x.o("driver")?.let { d -> Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt(carOf(d)); Muted("${d.s("name")} · ${d.s("plate")}") }; if (d.s("phone").isNotEmpty()) Round("call", T("Qo‘ng‘iroq")) { openUri("tel:" + d.s("phone")) } } }
            val p = x.point("pick"); if (p != null) Muted("${T("Olib ketish")}: ${p.title}") else x.o("station")?.let { Muted("${T("Jo‘nash bekati")}: ${it.s("name")}") }
            if (x.s("status") != "in" && !x.b("gone")) Btn(T("Bekor qilish"), Modifier.fillMaxWidth(), "d") { drop = x.l("id") } } }
        if (lines?.isEmpty() == true) Muted(T("Hali yo‘nalish yo‘q"))
        if (l.isNotEmpty()) Card { Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(8.dp), Alignment.CenterVertically) {
                Tile(Modifier.weight(1f), pad = 12.dp, on = { side = "a" }) { Muted(T("Qayerdan")); Txt(name[a] ?: "", w = FontWeight.SemiBold, max = 1) }
                Round("swap", T("Almashtirish")) { if (l.any { it.l("from_city") == b && it.l("to_city") == a }) { val x = a; a = b; b = x } else App.toast = T("Teskari yo‘nalish yo‘q") }
                Tile(Modifier.weight(1f), pad = 12.dp, on = { side = "b" }) { Muted(T("Qayerga")); Txt(name[b] ?: "", w = FontWeight.SemiBold, max = 1) } }
            val near = listOf(today() to "Bugun", today(1) to "Ertaga", today(2) to "Indinga"); Chips { near.forEach { (k, n) -> Chip(T(n), day == k) { day = k } }; Chip(if (near.any { it.first == day }) T("Boshqa kun") else dayName(day), near.none { it.first == day }) { cal = true } } }
        list?.forEach { x -> val f = x.o("free")!!; val n = x.o("line")!!; val d = x.o("driver")!!; val s = f.i("seats"); Card {
            Row(verticalAlignment = Alignment.CenterVertically) { H(hm(x.s("leave_at"))); Muted("  " + n.s("class"), Modifier.weight(1f), 15.sp); Txt(som(n.l("seat")), size = 17.sp, w = FontWeight.SemiBold) }
            Txt(carOf(d)); Muted(d.s("name") + if (d.s("rating").isNotEmpty()) " · ★ ${d.s("rating")}" else "")
            Chips { Tag(if (s > 0) "$s ${T("ta bo‘sh joy")}" else T("Joy qolmagan")); if (s > 0 && f.b("front")) Tag(T("Oldi bo‘sh")); if (x.i("queue") > 0) Tag("${T("Bekatda")} · №${x.i("queue")}", C.softOn) }
            if (x.s("note").isNotEmpty()) Muted(x.s("note"))
            Btn(T(if (s > 0) "Joy band qilish" else "Posilka yuborish"), Modifier.fillMaxWidth()) { if (App.logged) book = n to x else nav.go("login") } } }
        list?.let { r -> Card { H(T(if (r.isEmpty()) "Bu kunga reys ochilmagan" else "Mos reys yo‘qmi?"), size = 18.sp); Muted(T("Vaqtingizni yozing, haydovchi topilishi bilan xabar beramiz"), size = 15.sp)
            l.filter { it.l("from_city") == a && it.l("to_city") == b }.forEach { n -> Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt(n.s("class"), w = FontWeight.Medium); Muted("${T("o‘rindiq")} ${som(n.l("seat"))}") }; Btn(T("So‘rov qoldirish"), kind = "s") { if (App.logged) book = n to null else nav.go("login") } } } } }
    }
    if (side.isNotEmpty()) Sheet(T(if (side == "a") "Qayerdan" else "Qayerga"), { side = "" }) { l.filter { side == "a" || it.l("from_city") == a }.map { it.l(if (side == "a") "from_city" else "to_city") }.distinct().forEach { c -> Chip(name[c] ?: "", c == if (side == "a") a else b, Modifier.fillMaxWidth()) { if (side == "b") b = c else { a = c; if (l.none { it.l("from_city") == c && it.l("to_city") == b }) b = l.first { it.l("from_city") == c }.l("to_city") }; side = "" } } }
    if (cal) DayPicker({ cal = false }) { if (it >= today()) day = it }
    if (drop > 0) Why("client", T("Bekor qilinsinmi?"), T("Bekor qilish"), { drop = 0 }) { w -> val id = drop; scope.act { App.post("/trips/bookings/$id/cancel", json("reason" to w)); own(); find(); App.refresh() } }
}

/** Bron: trip bo'lmasa so'rov doskaga tushadi */
@Composable private fun BookTrip(line: JSONObject, trip: JSONObject?, day: String, back: () -> Unit, done: () -> Unit) {
    val free = trip?.o("free"); val prices = line.o("parcel") ?: JSONObject(); val max = free?.i("seats") ?: line.i("seats"); val sizes = SIZES.filter { prices.l(it.first) > 0 }
    val kinds = listOfNotNull(("seat" to "O‘rindiq").takeIf { max > 0 }, ("car" to "Butun mashina").takeIf { line.l("car") > 0 && free?.b("car") != false }, ("parcel" to "Posilka").takeIf { sizes.isNotEmpty() && (free == null || free.i("parcels") > 0) })
    var kind by remember { mutableStateOf(kinds.firstOrNull()?.first ?: "") }; var seats by remember { mutableIntStateOf(1) }; var front by remember { mutableStateOf(false) }; var size by remember { mutableStateOf(sizes.firstOrNull()?.first ?: "") }; var pick by remember { mutableStateOf<P?>(null) }; var to by remember { mutableStateOf<P?>(null) }; var note by remember { mutableStateOf("") }; var pay by remember { mutableStateOf("cash") }
    var at by remember { mutableStateOf(if (day == today()) Date(System.currentTimeMillis() + 3600000) else Date.from(LocalDate.parse(day).atTime(8, 0).atZone(java.time.ZoneId.systemDefault()).toInstant())) }; var ask by remember { mutableStateOf("") }; var price by remember { mutableStateOf<JSONObject?>(null) }; var busy by remember { mutableStateOf(false) }; val scope = rememberCoroutineScope()
    fun body() = json("kind" to kind, "seats" to seats, "front" to (kind == "seat" && front), "size" to size, "pick" to pick?.json(), "drop" to to?.json(), "note" to note, "pay" to pay).apply { if (trip != null) put("trip_id", trip.l("id")) else { put("line_id", line.l("line_id")); put("back", line.i("back")); put("leave_at", iso(at)) } }
    LaunchedEffect(kind, seats, front, size, pick, to, at) { if (kind.isNotEmpty()) { price = null; try { price = App.post("/trips/price", body()) as? JSONObject } catch (e: ApiException) { App.toast = e.message ?: "" } } }
    if (ask == "pick" || ask == "drop") { BackHandler { ask = "" }; return PlaceSearch(T(if (ask == "pick") "Uydan olib ketish" else "Manzilgacha eltish"), null, { ask = "" }) { p -> if (ask == "pick") pick = p else to = p; ask = "" } }
    Page(way(line), back, plain = true) {
        if (kind.isEmpty()) return@Page Muted(T("Bu reysda joy qolmagan"))
        Card { if (trip != null) { H(whenAt(trip.s("leave_at")), size = 18.sp); Muted(carOf(trip.o("driver")!!)) } else Line2("clock", T("Vaqt"), v = local(at)) { ask = "when" } }
        Card { if (kinds.size > 1) Segment(kinds, kind) { kind = it }
            if (kind == "seat") { Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) { Txt(T("Nechta joy"), Modifier.weight(1f), 16.sp); Count(seats, max) { seats = it } }; if (free?.b("front") != false) Toggle(T("Oldingi o‘rindiq"), front, line.l("front_add").let { if (it > 0) "+" + som(it) else "" }) { front = it } }
            if (kind == "parcel") Chips { sizes.forEach { (k, n) -> Chip("${T(n)} · ${som(prices.l(k))}", size == k) { size = k } } } }
        Card { listOf(Triple("pick", "Uydan olib ketish", pick), Triple("drop", "Manzilgacha eltish", to)).forEach { (k, n, p) -> Toggle(T(n), p != null, p?.title ?: line.l(k + "_fee").let { if (it > 0) "+" + som(it) else "" }) { on -> if (on) ask = k else if (k == "pick") pick = null else to = null } }
            if (pick == null) line.o("station")?.let { Muted("${T("Jo‘nash bekati")}: ${it.s("name")}") }; Field(note, T("Izoh")) { note = it.take(200) } }
        Card { Segment(listOf("cash" to "Naqd", "wallet" to "Hamyon"), pay) { pay = it }; val pk = price?.optJSONArray("peak"); if (pk != null && pk.length() > 0) Muted((0 until pk.length()).joinToString { pk.optString(it) }); Row(verticalAlignment = Alignment.CenterVertically) { Txt(T("Jami"), Modifier.weight(1f), 16.sp); H(price?.let { som(it.l("price")) } ?: "…") }
            Btn(T(if (trip != null) "Joy band qilish" else "So‘rov yuborish"), Modifier.fillMaxWidth(), enabled = price != null && !busy) { busy = true; scope.act({ busy = false }) { val r = App.post("/trips/book", body()) as JSONObject; App.toast = T(if (r.s("status") == "booked") "Joy band qilindi" else "So‘rov doskaga qo‘yildi. Mashina topilsa xabar beramiz"); done() } } }
    }
    if (ask == "when") WhenPicker({ ask = "" }) { at = it }
}

/** Haydovchi: reyslarim, yo'lovchilar va doska */
@Composable internal fun DriverTrips(back: () -> Unit) {
    var d by remember { mutableStateOf<JSONObject?>(null) }; var new by remember { mutableStateOf(false) }; var ask by remember { mutableStateOf<Triple<String, String, suspend () -> Unit>?>(null) }; val scope = rememberCoroutineScope(); val here = rememberHere()
    suspend fun load() { d = App.obj("/driver/trips") }
    fun run(f: suspend () -> Unit) { scope.act { f(); load(); App.refresh() } }
    LaunchedEffect(Unit) { scope.act { load() }; while (true) { delay(20000); quiet { load() } } }
    LaunchedEffect(Unit) { App.events.collect { if (it.first == "trip") quiet { load() } } }
    val lines = d?.list("lines").orEmpty(); val trips = d?.list("trips").orEmpty()
    if (new) { BackHandler { new = false }; return NewTrip(lines, { new = false }) { b -> run { App.post("/driver/trips", b); new = false; App.toast = T("Reys ochildi") } } }
    Page(T("Reyslar"), back, plain = true) {
        if (d != null) { if (lines.isEmpty()) Card { Muted(T("Mashinangiz klassi uchun yo‘nalish hali yo‘q"), size = 15.sp) } else Btn(T("Reys ochish"), Modifier.fillMaxWidth()) { new = true } }
        trips.forEach { x -> val id = x.l("id"); val open = x.s("status") == "open"; val f = x.o("free")!!; val q = x.i("queue"); Card {
            Row(verticalAlignment = Alignment.CenterVertically) { H(way(x.o("line")!!), Modifier.weight(1f), 18.sp); State(x.s("status")) }
            Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt(whenAt(x.s("leave_at"))); Muted("${f.i("used")}/${x.i("seats")} ${T("joy band")}" + if (q > 0) " · ${T("navbatda")} №$q" else "") }; H(som(x.l("sum")), size = 20.sp) }
            x.list("bookings").forEach { b -> Rider(b, !open) { a -> val go: suspend () -> Unit = { App.post("/driver/bookings/${b.l("id")}/$a") }; if (a == "noshow") ask = Triple(T("Yo‘lovchi kelmadimi?"), T("Kelmadi"), go) else run(go) } }
            if (x.list("bookings").isEmpty()) Muted(T("Hali bron yo‘q"))
            if (open) { if (f.i("seats") > 0) Btn("+ " + T("Bekatdan yo‘lovchi"), Modifier.fillMaxWidth(), "s") { run { App.post("/driver/trips/$id/walk", json("seats" to 1)) } }
                if (x.o("line")!!.o("station") != null) Btn(T(if (q > 0) "Navbatdan chiqish" else "Navbatga turish"), Modifier.fillMaxWidth(), "s") { if (q > 0) run { App.post("/driver/trips/$id/queue", json("on" to false)) } else here { la, ln -> run { App.post("/driver/trips/$id/queue", json("on" to true, "lat" to la, "lng" to ln)) } } }
                Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(8.dp)) { Btn(T("Bekor qilish"), kind = "d") { ask = Triple(T("Reys bekor qilinsinmi?"), T("Bekor qilish")) { App.post("/driver/trips/$id/cancel") } }; Btn(T("Yo‘lga chiqdim"), Modifier.weight(1f)) { run { App.post("/driver/trips/$id/go") } } }
            } else Btn(T("Yetib keldik"), Modifier.fillMaxWidth()) { val n = x.list("bookings").count { it.s("status") == "booked" }; if (n > 0) ask = Triple(T("{n} ta yo‘lovchi chiqmagan. Reys yakunlansinmi?").replace("{n}", "$n"), T("Yakunlash")) { App.post("/driver/trips/$id/done") } else run { App.post("/driver/trips/$id/done") } } } }
        if (lines.isNotEmpty()) Card { H(T("Doska: mashina kutayotganlar"), size = 18.sp); val b = d?.list("board").orEmpty(); if (b.isEmpty()) Muted(T("Hozircha yo‘q"))
            b.forEach { x -> val t = trips.firstOrNull { it.s("status") == "open" && it.o("line")!!.l("line_id") == x.l("line_id") && it.o("line")!!.i("back") == x.i("back") }; Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt(way(x), w = FontWeight.SemiBold); Muted("${whenAt(x.s("leave_at"))} · ${what(x)} · ${som(x.l("price"))}") }; if (t != null) Btn(T("Olaman")) { run { App.post("/driver/trips/${t.l("id")}/take", json("booking" to x.l("id"))) } } else Muted(T("avval reys oching")) } } }
    }
    ask?.let { (t, y, f) -> Ask(t, y, { ask = null }, y != T("Yakunlash")) { run(f) } }
}
@Composable private fun Rider(b: JSONObject, gone: Boolean, on: (String) -> Unit) = Column(Modifier.fillMaxWidth().padding(vertical = 4.dp), Arrangement.spacedBy(6.dp)) {
    val s = b.s("status"); val p = if (s == "booked") b.point("pick") else if (s == "in" && gone) b.point("drop") else null
    Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(8.dp), Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Txt(b.s("name"), w = FontWeight.SemiBold); Muted("${what(b)} · ${som(b.l("price"))}" + if (b.s("pay") == "wallet") " (${T("Hamyon")})" else "") }; if (b.s("phone").isNotEmpty()) Round("call", T("Qo‘ng‘iroq")) { openUri("tel:" + b.s("phone")) }; if (p != null) Round("map", T("Navigator")) { openUri("google.navigation:q=${p.lat},${p.lng}") }; if (s != "booked" && !(s == "in" && gone)) State(s) }
    listOfNotNull(b.point("pick")?.let { "${T("Olib ketish")}: ${it.title}" }, b.point("drop")?.let { "${T("Eltish")}: ${it.title}" }, b.s("note").ifEmpty { null }).forEach { Muted(it) }
    if (s == "booked") Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(8.dp)) { if (gone) Btn(T("Kelmadi"), Modifier.weight(1f), "d") { on("noshow") }; Btn(T("Chiqdi"), Modifier.weight(1f)) { on("in") } } else if (s == "in" && gone) Btn(T("Tushdi"), Modifier.fillMaxWidth()) { on("done") }
}
@Composable private fun NewTrip(lines: List<JSONObject>, back: () -> Unit, save: (JSONObject) -> Unit) {
    var l by remember { mutableStateOf(lines.first()) }; var at by remember { mutableStateOf(Date((System.currentTimeMillis() / 3600000 + 2) * 3600000)) }; var seats by remember { mutableIntStateOf(l.i("seats")) }; var parcels by remember { mutableStateOf("5") }; var note by remember { mutableStateOf("") }; var ask by remember { mutableStateOf("") }
    Page(T("Yangi reys"), back, plain = true) {
        Card { Line2("road", T("Yo‘nalish"), way(l)) { ask = "line" }; Line2("clock", T("Vaqt"), v = local(at)) { ask = "when" } }
        Card { Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) { Txt(T("Bo‘sh joylar"), Modifier.weight(1f), 16.sp); Count(seats, l.i("seats")) { seats = it } }; Field(parcels, T("Nechta posilka olasiz"), type = KeyboardType.Number) { parcels = it.filter(Char::isDigit).take(2) }; Field(note, T("Izoh: yuk joyi, to‘xtash joylari")) { note = it.take(200) } }
        Btn(T("Reys ochish"), Modifier.fillMaxWidth()) { save(json("line_id" to l.l("line_id"), "back" to l.i("back"), "leave_at" to iso(at), "seats" to seats, "parcels" to (parcels.toIntOrNull() ?: 0), "note" to note)) }
    }
    if (ask == "line") Sheet(T("Yo‘nalish"), { ask = "" }) { lines.forEach { x -> Chip(way(x), x === l, Modifier.fillMaxWidth()) { l = x; seats = x.i("seats"); ask = "" } } }
    if (ask == "when") WhenPicker({ ask = "" }) { at = it }
}
