package uz.yogo.app

import android.Manifest
import android.app.Application
import android.graphics.Bitmap
import android.location.LocationManager
import androidx.compose.ui.test.*
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.test.core.app.ApplicationProvider
import java.io.File
import java.util.concurrent.TimeUnit
import org.json.JSONArray
import org.json.JSONObject
import uz.yogo.core.Ring
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Assert.assertEquals
import org.junit.Assume.assumeTrue
import org.junit.Before
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.RobolectricTestRunner
import org.robolectric.Shadows.shadowOf
import org.robolectric.annotation.Config
import org.robolectric.annotation.GraphicsMode
import uz.yogo.core.Api

/**
 * Haqiqiy server bilan to'liq yo'l: ekranlar bosiladi, ikkinchi tomonni API o'ynaydi.
 * Ishga tushirish: YOGO_LIVE=http://127.0.0.1:8080 ADMIN_PASS=... ./gradlew testClientDebugUnitTest
 * YOGO_LIVE bo'lmasa server talab qiladigan testlar o'tkazib yuboriladi. YOGO_SHOTS=papka bo'lsa suratga oladi.
 */
@RunWith(RobolectricTestRunner::class)
@GraphicsMode(GraphicsMode.Mode.NATIVE)
@Config(sdk = [35], qualifiers = "w400dp-h860dp-xxhdpi")
class ScreensTest {
    @get:Rule val ui = createComposeRule()
    private val live = System.getenv("YOGO_LIVE").orEmpty()
    private val chorsu = P("Chorsu bozori", 41.3266, 69.2350); private val station = P("Toshkent vokzali", 41.2917, 69.2867)
    private val n = (System.nanoTime() / 1000 % 10000000).toString().padStart(7, '0')

    @Before fun start() {
        val c = ApplicationProvider.getApplicationContext<Application>()
        shadowOf(c).grantPermissions(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION, "android.permission.POST_NOTIFICATIONS")
        val lm = c.getSystemService(LocationManager::class.java); shadowOf(lm).setProviderEnabled(LocationManager.GPS_PROVIDER, false); shadowOf(lm).setProviderEnabled(LocationManager.NETWORK_PROVIDER, false)
        if (live.isNotEmpty()) App.base = live; App.init(c); App.forgetForTest(); App.setLanguage("uz"); App.setDarkMode(false)
    }

    private fun shot(name: String) {
        val d = System.getenv("YOGO_SHOTS") ?: return; settle(2500); val views = android.view.inspector.WindowInspector.getGlobalWindowViews().filter { it.width > 0 }
        val b = Bitmap.createBitmap(1200, 2580, Bitmap.Config.ARGB_8888); val c = android.graphics.Canvas(b)
        views.forEach { it.draw(android.graphics.Canvas(b)) }; settle(2500); android.graphics.Canvas(b).drawColor(-1) // birinchi chizish xarita bo'laklarini so'raydi
        views.forEachIndexed { i, v -> if (i > 0) c.drawColor(0x66000000); c.save(); if (i > 0) c.translate((b.width - v.width) / 2f, (b.height - v.height).toFloat()); v.draw(c); c.restore() }
        File(d, "${App.role}-$name.png").outputStream().use { b.compress(Bitmap.CompressFormat.PNG, 100, it) }
    }
    /** Tarmoq haqiqiy vaqtda ishlaydi, Compose soati esa sinovniki: ikkalasini birga yurgizamiz */
    private fun settle(ms: Long) { val end = System.currentTimeMillis() + ms; while (System.currentTimeMillis() < end) { Thread.sleep(40); shadowOf(android.os.Looper.getMainLooper()).idleFor(40, TimeUnit.MILLISECONDS); ui.mainClock.advanceTimeBy(40) } }
    private fun see(s: String, sub: Boolean = true) { val end = System.currentTimeMillis() + 15000; while (ui.onAllNodesWithText(s, sub).fetchSemanticsNodes().isEmpty()) { if (System.currentTimeMillis() > end) throw AssertionError("Ko'rinmadi: $s; xabar: ${App.toast}"); settle(100) } }
    /** Birinchi ulashish vazifasi: bajarilgach soni bittaga kamayadi */
    private fun tapTask() { val q = { ui.onAllNodesWithText("Ulashish").fetchSemanticsNodes().size }; val n = q(); if (n == 0) return; ui.onAllNodes(hasText("Ulashish") and hasClick()).onFirst().performScrollTo().performClick(); val end = System.currentTimeMillis() + 15000; while (q() >= n) { if (System.currentTimeMillis() > end) throw AssertionError("Go berilmadi: ${App.toast}"); settle(100) } }
    private fun tap(s: String, sub: Boolean = false) {
        val m = hasText(s, sub) and !hasSetTextAction() and hasClick(); val end = System.currentTimeMillis() + 15000
        while (ui.onAllNodes(m).fetchSemanticsNodes().isEmpty()) { if (System.currentTimeMillis() > end) throw AssertionError("Tugma yo'q: $s; xabar: ${App.toast}"); settle(100) }
        val x = ui.onAllNodes(m).onLast(); runCatching { x.performScrollTo() }; settle(100); x.performClick(); settle(200)
    }
    /** Surib tasdiqlanadigan tugma: haqiqiy barmoq harakati */
    /** Oddiy bosish va yarmigacha surish qabul qilmaydi */
    private fun poke() { val x = ui.onAllNodes(hasText("olaman", true) and hasClickAction()).onLast(); x.performTouchInput { click() }; x.performTouchInput { swipe(centerLeft, center, 200) }; settle(900); see("olaman"); assertTrue("surilmasdan qabul qilindi", Ring.isOn()) }
    private fun slide(s: String, sub: Boolean = false) { see(s, sub); val x = ui.onAllNodes(hasText(s, sub) and hasClickAction()).onLast(); runCatching { x.performScrollTo() }; settle(200); x.performTouchInput { swipeRight(durationMillis = 400) }; settle(600) }
    private fun desc(s: String) { val end = System.currentTimeMillis() + 15000; while (ui.onAllNodesWithContentDescription(s).fetchSemanticsNodes().isEmpty()) { if (System.currentTimeMillis() > end) throw AssertionError("Belgi yo'q: $s"); settle(100) }; ui.onAllNodesWithContentDescription(s).onLast().let { runCatching { it.performScrollTo() }; it.performClick() }; settle(500) }
    private fun hasClick() = hasClickAction() or hasAnyAncestor(hasClickAction())
    private fun type(label: String, s: String) { see(label); ui.onAllNodes(hasSetTextAction() and hasText(label, true)).onFirst().performTextReplacement(s); settle(100) }

    private fun mail(phone: String) = phone.drop(1) + "@gmail.com"
    /** Kirish oynasi: email rejimida email ham so'raladi */
    private fun signIn(phone: String) { ui.waitUntil(15000) { App.config != null }; if (App.config?.s("login") == "email") type("Email (Gmail)", mail(phone)); type("Telefon raqamingiz", phone) }
    private fun api(phone: String, role: String): Api { val a = Api(live); val c = a.call("POST", "/auth/code", json("phone" to phone, "email" to mail(phone))) as JSONObject; a.token = (a.call("POST", "/auth/verify", json("phone" to phone, "email" to mail(phone), "code" to c.s("dev_code"), "role" to role, "name" to "Sinov")) as JSONObject).s("token"); return a }
    private fun Api.p(path: String, b: JSONObject = JSONObject()) = call("POST", path, b)
    private fun Api.g(path: String) = call("GET", path, null) as JSONObject
    private var staff = ""
    private fun admin(method: String, path: String, b: JSONObject? = null): JSONObject {
        val c = java.net.URL("$live$path").openConnection() as java.net.HttpURLConnection; c.requestMethod = method; c.setRequestProperty("Content-Type", "application/json"); if (staff.isNotEmpty()) c.setRequestProperty("Authorization", "Bearer $staff")
        if (b != null) { c.doOutput = true; c.outputStream.use { it.write(b.toString().toByteArray()) } }; val s = (if (c.responseCode < 400) c.inputStream else c.errorStream).bufferedReader().readText(); return JSONObject(s).also { check(it.optBoolean("ok")) { "$path: $s" } }
    }

    /** Hujjatlarini topshirib, tasdiqlangan ijrochi */
    private fun worker(role: String): Api {
        val a = api("+998${if (role == "driver") 93 else 94}$n", role); apply(a, role); approve(a); return a
    }
    private fun apply(a: Api, role: String) {
        a.p("/driver/profile", if (role == "driver") json("car" to "Chevrolet Cobalt", "color" to "Oq", "plate" to "01A${n.takeLast(3)}BC", "year" to 2023, "class_id" to 1) else json("transport" to "moto"))
        val o = java.io.ByteArrayOutputStream(); Bitmap.createBitmap(64, 64, Bitmap.Config.ARGB_8888).compress(Bitmap.CompressFormat.JPEG, 80, o)
        a.g("/driver").list("docs").forEach { a.upload("/driver/documents", o.toByteArray(), mapOf("kind" to it.s("kind"), "expires_on" to "2030-01-01")) }
    }
    private fun approve(a: Api) {
        val id = a.g("/me").l("id"); if (a.g("/driver").s("status") == "draft") a.p("/driver/apply")
        if (staff.isEmpty()) staff = admin("POST", "/api/v1/auth/login", json("email" to "admin@yogo.test", "password" to System.getenv("ADMIN_PASS"))).o("data")!!.s("token")
        admin("GET", "/api/admin/drivers/$id").o("data")!!.list("docs").forEach { admin("POST", "/api/admin/documents/${it.l("id")}", json("status" to "ok")) }; admin("POST", "/api/admin/drivers/$id/approve", JSONObject())
    }
    /** Taklif kelguncha joylashuvni yuborib turadi */
    /** Admin hammaga push yuboradi: telefonda bildirishnoma chiqadi, bosilsa xabarlar sahifasi ochiladi */
    private fun push(title: String) {
        admin("POST", "/api/admin/push", json("to" to App.role, "title" to title, "text" to "20% chegirma")); val nm = shadowOf(App.ctx.getSystemService(android.app.NotificationManager::class.java))
        val end = System.currentTimeMillis() + 15000; val q = { nm.allNotifications.filter { it.extras.getString("android.title") == title } }
        while (q().isEmpty()) { if (System.currentTimeMillis() > end) throw AssertionError("Push kelmadi"); settle(200) }
        settle(1500); assertEquals(1, q().size); assertEquals("push", q()[0].channelId); val go = shadowOf(q()[0].contentIntent).savedIntent.getStringExtra(uz.yogo.core.Notices.GO)!!; assertTrue(go, go.matches(Regex("notice/\\d+")))
        App.open = go; see(title); see("20% chegirma"); shot("9-xabar"); desc("Orqaga")
        App.open = "notices"; see("Bildirishnomalar"); see(title); shot("9-xabarlar"); tap(title, true); see("Xabar", false); see("20% chegirma"); desc("Orqaga"); see("Bildirishnomalar"); desc("Orqaga")
    }
    private fun offer(a: Api, rt: String, id: Long) { val end = System.currentTimeMillis() + 25000; while (System.currentTimeMillis() < end) { a.position(rt, 41.3270, 69.2355, 90, false); if (a.g("/driver").o("offer")?.o("ride")?.l("id") == id) return; Thread.sleep(1000) }; throw AssertionError("Taklif kelmadi") }
    private fun order(a: Api, service: String, at: P = chorsu, leave: Boolean = false): Long { val b = json("service" to service, "from" to at.json(), "to" to station.json(), "parcel_size" to "small", "receiver_name" to "Aziz", "receiver_phone" to "+998901234567"); val q = a.p("/quote", b) as JSONObject; val c = q.list("classes").let { l -> l.firstOrNull { it.s("kind") == "courier" } ?: l.first() }; return (a.p("/rides", b.put("quote_id", q.s("quote_id")).put("class_id", c.l("class_id")).put("pay", "cash").put("leave_door", leave)) as JSONObject).l("id") }

    @Test fun offlineShowsRetry() { App.base = "http://127.0.0.1:9"; App.init(ApplicationProvider.getApplicationContext()); ui.setContent { YogoTheme { Root() } }; see("Qayta urinish") }

    @Test fun clientRide() {
        assumeTrue(App.role == "client" && live.isNotEmpty()); val d = worker("driver"); d.p("/driver/online", json("on" to true)); val rt = d.g("/config").s("rt")
        try {
            val nav = Nav(); ui.setContent { YogoTheme { Root(nav) } }; see("Qayerga boramiz?"); shot("1-bosh")
            tap("Qayerdan"); type("Manzilni yozing", "Chorsu"); settle(1500); tap("Chorsu", true); tap("Qayerga boramiz?"); type("Manzilni yozing", "aeroport"); settle(1500); tap("aeroporti", true)
            see("Buyurtma berish"); repeat(4) { d.position(rt, 41.3270, 69.2355, 90, false); settle(3500) }; shot("2-narx"); tap("Naqd"); see("Hamyonni to‘ldirish"); shot("2-tolov"); tap("Naqd"); settle(600)
            tap("Yuk tashish"); see("Furgon, 1,5 t"); settle(500); shot("2-yuk"); tap("Xizmatlar"); see("Ijara"); shot("2-xizmat"); desc("Yopish"); settle(600); tap("Yetkazish"); see("Qabul qiluvchi"); shot("2-posilka"); tap("Taksi"); see("Ekonom")
            tap("Tafsilotlar"); see("Bolalar o'rindig'i"); shot("3-tafsilot"); desc("Keyingi tarif"); see("Komfort"); settle(400); shot("3-tarif2"); tap("Haydovchiga izoh"); type("Izoh", "Sinov"); tap("Saqlash"); settle(600); see("Sinov"); tap("Qidiruvni tezlashtirish"); tap("+2", true); settle(600)
            repeat(5) { desc("Keyingi tarif"); settle(200) }; see("Ekonom"); desc("Yopish"); settle(400); see("Buyurtma berish")
            tap("Buyurtma berish", true); signIn("+99890$n"); type("Ismi", "Madina"); shot("4-kirish"); tap("Kod olish"); tap("Tasdiqlash"); tap("Buyurtma berish", true); see("Mashina qidiryapmiz")
            val id = nav.top.removePrefix("ride/").toLong(); shot("5-qidiruv"); settle(500); assertEquals(2000, App.api.g("/rides/$id").i("raised")); offer(d, rt, id); d.p("/driver/offers/$id/accept"); see("Chevrolet Cobalt"); shot("6-haydovchi")
            val r = d.g("/rides/$id"); assertEquals("Sinov", r.s("comment"))
            tap("Haydovchi bilan aloqa"); see("Yozish"); shot("6-aloqa"); tap("Yozish"); type("Xabar", "Salom"); ui.onNodeWithContentDescription("Yuborish").performClick(); settle(1500); see("Salom", false); assertEquals("Salom", (d.call("GET", "/chat/ride/$id", null) as JSONArray).getJSONObject(0).s("text")); ui.onNodeWithContentDescription("Orqaga").performClick(); see("Chevrolet Cobalt"); push("Aksiya $n"); see("Chevrolet Cobalt")
            d.p("/driver/rides/$id/arrived"); see("Yetib keldi"); d.p("/driver/rides/$id/start", json("pin" to App.api.g("/rides/$id").s("pin"))); see("Safarda"); d.p("/driver/rides/$id/done"); see("Safar qanday o‘tdi?"); shot("7-baho")
            ui.onNodeWithContentDescription("5").performClick(); tap("Yuborish"); settle(1000); assertEquals(true, App.api.g("/rides/$id").b("rated"))
            for ((p, s) in listOf("rides" to "Safarlar", "wallet" to "Harakatlar", "me" to "Manzillarim", "help" to "Yangi murojaat", "returns" to "Qaytish reyslari")) { ui.runOnIdle { nav.home(); nav.go(p) }; see(s); shot("8-$p") }
            ui.runOnIdle { nav.home(); App.setDarkMode(true); App.setLanguage("ru") }; see("Куда едем?"); shot("9-tungi")
        } finally { d.p("/driver/online", json("on" to false)) }
    }

    /** Admin qo'shgan radar: ilova oladi, ovoz bilan aytadi, ekranda belgi chiqadi */
    private fun radar() {
        val at = 41.3270 to 69.2355; admin("POST", "/api/admin/table/radars", json("name" to "Sinov", "lat" to at.first + .0027, "lng" to at.second, "kmh" to 60, "active" to 1))
        val l = android.location.Location("gps").apply { latitude = at.first; longitude = at.second; bearing = 0f; accuracy = 5f; speed = 20f; time = System.currentTimeMillis() }; val old = uz.yogo.core.LineService.last; uz.yogo.core.LineService.last = l
        val r = uz.yogo.core.Radar(); r.load(App.ctx, App.api, l); r.move(App.ctx, l); assertEquals("60", uz.yogo.core.Radar.said); see("Radar 300 m"); see("72 km/soat"); settle(2500); shot("3-radar")
        r.move(App.ctx, l.apply { latitude += .004; speed = 14f }); assertEquals(null, uz.yogo.core.Radar.hit); settle(1500); assertTrue("radar belgisi qoldi", ui.onAllNodesWithText("Radar 300 m", true).fetchSemanticsNodes().isEmpty()); uz.yogo.core.LineService.last = old
    }

    @Test fun workerRide() {
        assumeTrue(App.role == "driver" && live.isNotEmpty()); val phone = "+99893$n"
        ui.setContent { YogoTheme { Root() } }; signIn(phone); type("Ismi", "Bobur"); shot("1-kirish"); tap("Kod olish"); tap("Tasdiqlash"); see("Qanday ishlaysiz?"); tap("Komfort"); tap("Ekonom"); shot("2-ariza"); tap("Davom etish")
        tap("Chevrolet Cobalt"); desc("Oq"); type("Yili", "2023"); type("Davlat raqami", "01A${n.takeLast(3)}BC"); shot("2-mashina"); tap("Davom etish"); see("Texpasport"); shot("2-hujjat"); apply(App.api, App.role); see("6/6"); tap("Davom etish"); see("Ma’lumotlarni tekshiring"); shot("2-tekshir"); tap("Tekshiruvga yuborish"); see("Ariza tekshirilmoqda"); shot("2-kutish"); approve(App.api); see("Liniyaga chiqish"); shot("3-liniya"); push("Aksiya $n"); see("Liniyaga chiqish")
        tap("Liniyaga chiqish"); see("Buyurtma qidirilmoqda"); shot("3-navbatda"); val rt = App.rt; radar()
        if (App.role == "driver") { // javobsiz 6 ta posilka: talab zonasi paydo bo'ladi
            App.api.p("/driver/profile", json("take_delivery" to false)); App.api.position(rt, 41.3270, 69.2355, 90, false); uz.yogo.core.LineService.last = android.location.Location("t").apply { latitude = 41.3270; longitude = 69.2355; bearing = 40f }
            val o = listOf(41.327 to 69.235, 41.335 to 69.27, 41.30 to 69.24, 41.285 to 69.21, 41.29 to 69.30, 41.31 to 69.33, 41.35 to 69.32, 41.28 to 69.22).chunked(3).flatMapIndexed { i, l -> val c = api("+9989$i${n.takeLast(7)}", "client"); l.map { (la, ln) -> c to order(c, "delivery", P("Sinov joyi", la, ln)) } }
            try { settle(32000); see("Yuqori talab"); shot("3-talab"); tap("Yuqori talab"); see("Yo‘l chizish"); settle(1500); shot("3-zona"); tap("Yo‘l chizish"); see("Navigator"); shot("3-yol"); desc("Yopish"); see("Kunlik maqsad") } finally { o.forEach { (c, i) -> c.p("/rides/$i/cancel") } }
        }
        val c = api("+99897$n", "client"); val id = order(c, if (App.role == "driver") "taxi" else "delivery")
        try {
            offer(App.api, rt, id); see("olaman"); assertTrue("musiqa chalinmadi", Ring.isOn()); shot("4-taklif"); poke(); slide("olaman", true); see("Yetib keldim"); assertFalse("musiqa to'xtamadi", Ring.isOn()); shot("5-safar"); tap("Yetib keldim"); tap("Safarni boshlash")
            c.g("/rides/$id").s("pin").takeIf { it.isNotEmpty() }?.let { type("Kod", it); tap("Tasdiqlash") }; see("Yakunlash"); shot("6-yolda"); tap("Yakunlash")
            c.g("/rides/$id").s("receiver_code").takeIf { it.isNotEmpty() }?.let { type("Kod", it); tap("Tasdiqlash") }; see("ta safar"); assertEquals("done", c.g("/rides/$id").s("status"))
            desc("Menyu"); shot("7-menyu"); tap("Daromad"); see("Komissiya"); shot("7-daromad"); desc("Orqaga"); if ((App.api.call("GET", "/driver/goals", null) as JSONArray).length() > 0) { desc("Menyu"); tap("Maqsadlar"); see("Mening maqsadlarim"); see("/ 5 ta buyurtma"); shot("8-maqsad"); see("Go yig‘ish"); tapTask(); shot("8-go"); tap("Qanday ishlaydi"); see("Bitta mijoz"); shot("8-qoida"); ui.onAllNodesWithContentDescription("Orqaga").onFirst().performClick(); settle(500); see("Kunlik maqsad") }; if (App.on("board")) { desc("Menyu"); tap("Oldindan"); see("Meniki"); desc("Orqaga") }; desc("Menyu"); tap("Sozlama"); see("Kunlik maqsad"); shot("9-sozlama")
        } finally { App.api.p("/driver/online", json("on" to false)) }
    }

    @Test fun courierRide() {
        assumeTrue(App.role == "courier" && live.isNotEmpty()); val nav = Nav()
        ui.setContent { YogoTheme { Root(nav) } }; signIn("+99894$n"); type("Ismi", "Bobur"); shot("1-kirish"); tap("Kod olish"); tap("Tasdiqlash"); see("Nimada yetkazasiz?"); tap("Mototsikl"); shot("2-ariza")
        tap("Davom etish"); see("Selfi"); apply(App.api, App.role); see("2/2"); tap("Davom etish"); tap("Tekshiruvga yuborish"); see("Ariza tekshirilmoqda"); approve(App.api); see("Liniyaga chiqish"); settle(5000); shot("3-liniya"); push("Aksiya $n"); see("Liniyaga chiqish")
        // Oxirigacha surilmasa hech narsa bo'lmaydi
        ui.onAllNodes(hasText("Liniyaga chiqish") and hasClickAction()).onLast().performTouchInput { swipe(centerLeft, center, 300) }; settle(1500); assertEquals(false, App.api.g("/driver").b("online"))
        slide("Liniyaga chiqish"); see("Buyurtma qidirilmoqda"); val rt = App.rt; uz.yogo.core.LineService.last = android.location.Location("t").apply { latitude = 41.3270; longitude = 69.2355; bearing = 40f }; settle(2500); shot("3-navbatda"); radar()
        val c = api("+99897$n", "client"); val id = order(c, "delivery")
        try {
            offer(App.api, rt, id); see("olaman"); see("Posilka: kichik"); assertTrue("musiqa chalinmadi", Ring.isOn()); shot("4-taklif"); poke(); slide("olaman", true); see("Posilkani olishga boring"); assertFalse("musiqa to'xtamadi", Ring.isOn()); see("Yuboruvchi"); shot("5-olish"); slide("Yetib keldim"); slide("Posilkani oldim")
            c.g("/rides/$id").s("pin").takeIf { it.isNotEmpty() }?.let { type("Kod", it); tap("Tasdiqlash") }; see("Posilkani yetkazing"); see("Aziz"); shot("6-topshirish"); slide("Topshirdim")
            c.g("/rides/$id").s("receiver_code").takeIf { it.isNotEmpty() }?.let { type("Kod", it); tap("Tasdiqlash") }; see("1 ta buyurtma"); assertEquals("done", c.g("/rides/$id").s("status"))
            // Eshik oldiga: suratsiz yakunlanmaydi
            val two = order(c, "delivery", leave = true); offer(App.api, rt, two); see("Eshik oldiga qoldirish"); slide("olaman", true); see("Posilkani olishga boring"); slide("Yetib keldim"); slide("Posilkani oldim"); c.g("/rides/$two").s("pin").takeIf { it.isNotEmpty() }?.let { type("Kod", it); tap("Tasdiqlash") }
            see("Yakunlash uchun surat kerak"); shot("6-surat"); slide("Topshirdim"); settle(1500); assertEquals("started", c.g("/rides/$two").s("status"))
            val o = java.io.ByteArrayOutputStream(); Bitmap.createBitmap(64, 64, Bitmap.Config.ARGB_8888).compress(Bitmap.CompressFormat.JPEG, 80, o); App.api.upload("/driver/rides/$two/photo", o.toByteArray(), emptyMap()); see("Surat olindi"); slide("Topshirdim"); see("2 ta buyurtma"); assertEquals("done", c.g("/rides/$two").s("status"))
            tap("Pul"); see("Bugun"); see("Hisob"); shot("7-pul"); tap("Bugun"); see("Komissiya"); shot("7-daromad"); desc("Orqaga")
            tap("Muloqot"); see("Dispetcher"); shot("8-muloqot"); tap("Bildirishnomalar"); desc("Orqaga"); see("Xizmat xabarlari") // bo'lim saqlanib qoladi
            tap("Profil"); see("Harakatlanish turi"); shot("8-profil"); tap("Harakatlanish turi"); tap("Velosiped"); settle(1500); assertEquals("bike", App.api.g("/driver").s("transport")); shot("8-transport"); desc("Orqaga")
            if ((App.api.call("GET", "/driver/goals", null) as JSONArray).length() > 0) { tap("Maqsadlar"); see("Mening maqsadlarim"); see("Go yig‘ish"); tapTask(); shot("8-go"); desc("Orqaga") }
            if (App.on("board")) { tap("Oldindan"); see("Meniki"); desc("Orqaga") }; tap("Sozlama"); see("Kunlik maqsad"); shot("9-sozlama"); desc("Orqaga")
            tap("Buyurtmalar"); see("Liniyadan chiqish"); ui.runOnIdle { App.setDarkMode(true); App.setLanguage("ru") }; see("Заказы"); shot("9-tungi")
        } finally { App.api.p("/driver/online", json("on" to false)) }
    }
}
