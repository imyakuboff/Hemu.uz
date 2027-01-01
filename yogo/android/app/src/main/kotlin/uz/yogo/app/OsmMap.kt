package uz.yogo.app

import android.content.Context
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Canvas
import android.graphics.ColorMatrix
import android.graphics.ColorMatrixColorFilter
import android.graphics.Paint
import android.graphics.drawable.BitmapDrawable
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.padding
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clipToBounds
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.lifecycle.compose.LifecycleResumeEffect
import java.io.File
import org.osmdroid.config.Configuration
import org.osmdroid.events.MapEventsReceiver
import org.osmdroid.tileprovider.tilesource.OnlineTileSourceBase
import org.osmdroid.tileprovider.tilesource.TileSourcePolicy
import org.osmdroid.util.BoundingBox
import org.osmdroid.util.GeoPoint
import org.osmdroid.util.MapTileIndex
import org.osmdroid.views.CustomZoomButtonsController
import org.osmdroid.views.MapView
import org.osmdroid.views.Projection
import org.osmdroid.views.overlay.MapEventsOverlay
import org.osmdroid.views.overlay.Marker
import org.osmdroid.views.overlay.Overlay
import org.osmdroid.views.overlay.Polyline

/** Yo'l uchlari: xarita shularga moslab yaqinlashadi */
private val KEY = setOf("a", "b", "ak", "bk", "here")
/** Xaritadagi belgi. kind: "here" olib ketish joyi, "a"/"b" yo'l uchlari (haydovchida "ak"/"bk"), "me" o'zim yoki mashina surati (t-taxi, t-black, t-van, t-moto) */
data class Pin(val lat: Double, val lng: Double, val kind: String, val heading: Float = 0f, val label: String = "", val sub: String = "", val min: Int = 0)

fun carPin(x: org.json.JSONObject, code: String = x.s("code")): Pin? = if (x.isNull("lat")) null else Pin(x.optDouble("lat"), x.optDouble("lng"),
    when { x.s("kind") == "courier" || x.s("transport").let { it.isNotEmpty() && it != "car" } -> "t-moto"; code in listOf("business", "premier") -> "t-black"; code in listOf("minivan", "van", "truck") -> "t-van"; else -> "t-taxi" }, x.optDouble("heading", 0.0).toFloat())

/** Boshqaruv panelida ko'rsatilgan OpenStreetMap manzili ({z}/{x}/{y}) */
private class Tiles(val url: String) : OnlineTileSourceBase("yogo" + url.hashCode(), 1, 19, 256, ".png", arrayOf(url), "© OpenStreetMap", TileSourcePolicy(2, TileSourcePolicy.FLAG_NO_BULK or TileSourcePolicy.FLAG_NO_PREVENTIVE or TileSourcePolicy.FLAG_USER_AGENT_MEANINGFUL)) {
    override fun getTileURLString(i: Long): String = url.replace("{z}", "${MapTileIndex.getZoom(i)}").replace("{x}", "${MapTileIndex.getX(i)}").replace("{y}", "${MapTileIndex.getY(i)}").replace("{s}", "a")
    // Bo'laklar bizning ranglarga bo'yaladi
    override fun getDrawable(path: String): android.graphics.drawable.Drawable? = super.getDrawable(path).also(::tint)
    override fun getDrawable(input: java.io.InputStream): android.graphics.drawable.Drawable? = super.getDrawable(input).also(::tint)
}
/** Asl rang -> yangi rang jadvali (32x32x32), ro'yxat sayt bilan bitta: mapcolors.js */
private val LUT by lazy { val h = { s: String, o: Int -> IntArray(3) { s.substring(o + it * 2, o + it * 2 + 2).toInt(16) } }; val p = App.ctx.assets.open("map.txt").bufferedReader().readLines().filter { it.length >= 13 }.map { h(it, 0) to h(it, 7) }
    IntArray(32768) { i -> val r = (i shr 10) * 255.0 / 31; val g = (i shr 5 and 31) * 255.0 / 31; val b = (i and 31) * 255.0 / 31; var s = 0.0; var x = 0.0; var y = 0.0; var z = 0.0
        for ((a, c) in p) { val d = (r - a[0]) * (r - a[0]) + (g - a[1]) * (g - a[1]) + (b - a[2]) * (b - a[2]) + 30; val w = 1 / (d * d); s += w; x += w * c[0]; y += w * c[1]; z += w * c[2] }
        (0xFF shl 24) or ((x / s).toInt() shl 16) or ((y / s).toInt() shl 8) or (z / s).toInt() } }
private fun tint(t: android.graphics.drawable.Drawable?) { val b = (t as? BitmapDrawable)?.bitmap ?: return; if (!b.isMutable) return; val w = b.width; val px = IntArray(w * b.height); b.getPixels(px, 0, w, 0, 0, w, b.height); val q = { v: Int -> (v * 31 + 127) / 255 }
    for (i in px.indices) { val c = px[i]; px[i] = LUT[(q(c shr 16 and 255) shl 10) or (q(c shr 8 and 255) shl 5) or q(c and 255)] }; b.setPixels(px, 0, w, 0, 0, w, b.height) }

/** Tungi xarita: kulrangga o'tkazib, teskari qilamiz va to'q ko'k tusga keltiramiz */
private val NIGHT = ColorMatrixColorFilter(floatArrayOf(-.62f, 0f, 0f, 0f, 178f, 0f, -.6f, 0f, 0f, 178f, 0f, 0f, -.56f, 0f, 186f, 0f, 0f, 0f, 1f, 0f))
private val icons = HashMap<String, BitmapDrawable>()
private const val CYAN = 0xFF38C8EA.toInt(); private val CLIENT = App.role == "client"; private val BLUE = (if (App.role == "courier") 0xFF406FE5 else 0xFF0A5FE0).toInt(); private const val PICK = 0xFF0B9E74.toInt(); private const val INK = 0xFF16181D.toInt()
private fun paint(c: Int) = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = c }
private fun face(c: Context, id: Int) = androidx.core.content.res.ResourcesCompat.getFont(c, id)
/** Kattalashtirilgan belgi (24x24) */
private fun glyph(cv: Canvas, n: String, x: Float, y: Float, size: Float, color: Int) { cv.save(); cv.translate(x, y); cv.scale(size / 24, size / 24); cv.drawPath(androidx.core.graphics.PathParser.createPathFromPathData(SOLID.getValue(n)).apply { fillType = android.graphics.Path.FillType.EVEN_ODD }, paint(color)); cv.restore() }
private fun icon(c: Context, k: String): BitmapDrawable = icons.getOrPut(k) {
    val d = c.resources.displayMetrics.density
    if (k in listOf("a", "b", "ak", "bk")) { val s = (24 * d).toInt(); val b = Bitmap.createBitmap(s, s, Bitmap.Config.ARGB_8888); val cv = Canvas(b); val r = s / 2f; cv.drawCircle(r, r, r, paint(when (k) { "a" -> if (CLIENT) BLUE else CYAN; "b" -> if (CLIENT) INK else BLUE; else -> INK })); cv.drawCircle(r, r, r * .38f, paint(-1)); BitmapDrawable(c.resources, b) }
    else if (k.startsWith("cam")) { val s = (30 * d).toInt(); val b = Bitmap.createBitmap(s, s, Bitmap.Config.ARGB_8888); val cv = Canvas(b); val r = s / 2f; cv.drawCircle(r, r, r, paint(0xFFD63A3F.toInt())); cv.drawCircle(r, r, r * .72f, paint(-1)) // tezlik belgisi
        val t = android.text.TextPaint(paint(INK)).apply { textSize = (if (k.length > 5) 10 else 12) * d; typeface = face(c, R.font.inter_semibold); textAlign = Paint.Align.CENTER }; cv.drawText(k.drop(3).ifEmpty { "?" }, r, r - (t.ascent() + t.descent()) / 2, t); BitmapDrawable(c.resources, b) }
    else if (k == "me") { val s = (44 * d).toInt(); val b = Bitmap.createBitmap(s, s, Bitmap.Config.ARGB_8888); val cv = Canvas(b); cv.scale(s / 44f, s / 44f) // yo'nalish strelkasi: chap yuzi och, o'ng yuzi to'q
        val l = android.graphics.Path().apply { moveTo(22f, 3f); lineTo(7f, 38f); quadTo(6f, 41f, 9f, 40f); lineTo(22f, 34f); close() }; val r = android.graphics.Path().apply { moveTo(22f, 3f); lineTo(37f, 38f); quadTo(38f, 41f, 35f, 40f); lineTo(22f, 34f); close() }
        cv.drawPath(l, paint(-1).apply { setShadowLayer(3f, 0f, 1f, 0x55000000) }); val co = App.role == "courier"; cv.drawPath(l, paint((if (co) 0xFFFFC21A else 0xFF4FA3FF).toInt())); cv.drawPath(r, paint((if (co) 0xFFE08A00 else 0xFF1D5FE0).toInt())); BitmapDrawable(c.resources, b) }
    else { val src = c.assets.open("cars/$k.webp").use { BitmapFactory.decodeStream(it) }; val h = (if (k == "t-moto") 36 else 46) * d; BitmapDrawable(c.resources, Bitmap.createScaledBitmap(src, (src.width * h / src.height).toInt(), h.toInt(), true)) }
}

/** Tayyor yorliq: rasm va nuqtaga tegib turadigan balandligi (0..1) */
private class Tag2(val d: BitmapDrawable, val y: Float)
private val bubbles = android.util.LruCache<String, Tag2>(24)
/** Nuqta ustidagi oq pufak: rangli kvadratda belgi va ikki qator matn. "here": tayoqchali katta pufak, atrofida doira */
private fun bubble(c: Context, p: Pin): Tag2 = bubbles.get(p.kind + p.label + "|" + p.sub + p.min) ?: if (CLIENT && p.kind != "b") pickup(c, p).also { bubbles.put(p.kind + p.label + "|" + p.sub + p.min, it) } else run {
    val d = c.resources.displayMetrics.density; val here = p.kind == "here"; val plain = p.kind == "b"; val two = p.sub.isNotEmpty(); val dark = p.kind.endsWith("k")
    val a = android.text.TextPaint(paint(INK)).apply { textSize = (if (here) 15 else 14) * d; typeface = face(c, if (here || plain) R.font.inter_regular else R.font.inter_medium) }; val s = android.text.TextPaint(paint(if (here) BLUE else 0xFF8A8F99.toInt())).apply { textSize = 13 * d; typeface = face(c, R.font.inter_regular) }
    val name = android.text.TextUtils.ellipsize(p.label, a, 190 * d, android.text.TextUtils.TruncateAt.END).toString(); val sq = if (plain) 0f else (if (here) 46 else 40) * d; val tx = if (plain) 12 * d else sq + 14 * d
    val w = maxOf(a.measureText(name), s.measureText(p.sub)) + tx + 12 * d; val h = if (plain) (if (two) 46 else 34) * d else sq + 6 * d; val m = 5 * d; val halo = 74 * d
    val bw = if (here) maxOf(w + 2 * m, halo * 2) else w + 2 * m; val dot = if (here) h + m + 38 * d else h + m + 8 * d; val bh = if (here) dot + halo else dot + 14 * d
    val b = Bitmap.createBitmap(bw.toInt() + 1, bh.toInt() + 1, Bitmap.Config.ARGB_8888); val cv = Canvas(b); val cx = bw / 2; val x0 = cx - w / 2
    if (here) { cv.drawCircle(cx, dot, halo, paint(0x24406FE5)); cv.drawRect(cx - 2 * d, h, cx + 2 * d, dot, paint(INK)); cv.drawCircle(cx, dot, 9 * d, paint(-1)); cv.drawCircle(cx, dot, 7.5f * d, paint(BLUE)); cv.drawCircle(cx, dot, 2.8f * d, paint(-1)) }
    val body = android.graphics.Path().apply { addRoundRect(x0, m, x0 + w, m + h, 13 * d, 13 * d, android.graphics.Path.Direction.CW); if (!here) { moveTo(cx - 6 * d, m + h - 1); lineTo(cx, m + h + 6 * d); lineTo(cx + 6 * d, m + h - 1); close() } }
    cv.drawPath(body, paint(-1).apply { setShadowLayer(4 * d, 0f, d, 0x38000000) })
    if (!plain) { val o = 3 * d; cv.drawRoundRect(x0 + o, m + o, x0 + o + sq, m + o + sq, 11 * d, 11 * d, paint(if (dark) INK else CYAN)); val g = sq * .52f; glyph(cv, if (p.kind == "bk") "end" else if (App.role == "courier") "boxf" else "hail", x0 + o + (sq - g) / 2, m + o + (sq - g) / 2, g, if (dark) -1 else INK) }
    val mid = m + h / 2; if (p.sub.isEmpty()) cv.drawText(name, x0 + tx, mid + 5 * d, a) else if (here) { cv.drawText(p.sub, x0 + tx, mid - 5 * d, s); cv.drawText(name, x0 + tx, mid + 14 * d, a) } else { cv.drawText(name, x0 + tx, mid - 3 * d, a); cv.drawText(p.sub, x0 + tx, mid + 14 * d, s) }
    Tag2(BitmapDrawable(c.resources, b), if (here) dot / b.height else 1f).also { bubbles.put(p.kind + p.label + "|" + p.sub + p.min, it) }
}
/** Mijozda olib ketish joyi: yashil kvadratda necha daqiqa qolgani, qora tayoqcha, ko'k nuqta. Yozuv berilsa kvadrat oq pufak ichida turadi */
private fun pickup(c: Context, p: Pin): Tag2 {
    val d = c.resources.displayMetrics.density; val pill = p.sub.isNotEmpty(); val sq = 46 * d; val o = if (pill) 3 * d else 0f; val m = 6 * d; val txt = { s: Float, f: Int, k: Int -> android.text.TextPaint(paint(k)).apply { textSize = s * d; typeface = face(c, f) } }
    val a = txt(14f, R.font.inter_medium, INK); val s = txt(12f, R.font.inter_regular, 0xFF70757F.toInt()); val name = android.text.TextUtils.ellipsize(p.label, a, 150 * d, android.text.TextUtils.TruncateAt.END).toString()
    val w = if (pill) sq + 2 * o + 9 * d + maxOf(a.measureText(name), s.measureText(p.sub)) + 14 * d else sq; val h = sq + 2 * o; val dot = m + h + 26 * d; val b = Bitmap.createBitmap((w + 2 * m).toInt() + 1, (dot + 13 * d).toInt(), Bitmap.Config.ARGB_8888); val cv = Canvas(b); val cx = m + w / 2
    cv.drawCircle(cx, dot, 11 * d, paint(-1).apply { setShadowLayer(3 * d, 0f, d, 0x40000000) }); cv.drawCircle(cx, dot, 8 * d, paint(BLUE)); cv.drawRoundRect(cx - 1.5f * d, m + h - d, cx + 1.5f * d, dot, d, d, paint(INK))
    if (pill) cv.drawRoundRect(m, m, m + w, m + h, 17 * d, 17 * d, paint(-1).apply { setShadowLayer(4 * d, 0f, d, 0x38000000) })
    cv.drawRoundRect(m + o, m + o, m + o + sq, m + o + sq, 14 * d, 14 * d, paint(PICK)); val sx = m + o + sq / 2
    if (p.min > 0) { val n = txt(20f, R.font.inter_bold, -1).apply { textAlign = Paint.Align.CENTER }; val u = txt(11.5f, R.font.inter_semibold, -1).apply { textAlign = Paint.Align.CENTER }; cv.drawText("${p.min}", sx, m + o + 23 * d, n); cv.drawText(T("daq"), sx, m + o + 37 * d, u) } else glyph(cv, "man", sx - 12 * d, m + o + 11 * d, 24 * d, -1)
    if (pill) { val tx = m + 2 * o + sq + 7 * d; cv.drawText(name, tx, m + h / 2 - 3 * d, a); cv.drawText(p.sub, tx, m + h / 2 + 14 * d, s) }
    return Tag2(BitmapDrawable(c.resources, b), dot / b.height)
}

/** Talab yuqori joylar: serverdagi narx formulasidan. cells: kenglik, uzunlik, koeffitsiyent, zona raqami */
class Zone(val at: P, val x: Double, val plus: Long, val n: Int)
class Heat(val dy: Double, val dx: Double, val cells: List<DoubleArray>, val zones: List<Zone>) {
    companion object { fun of(j: org.json.JSONObject) = Heat(j.optDouble("dy"), j.optDouble("dx"), j.optJSONArray("cells").let { a -> (0 until (a?.length() ?: 0)).map { i -> a!!.getJSONArray(i).let { c -> DoubleArray(4) { c.getDouble(it) } } } }, j.list("zones").map { Zone(P("", it.optDouble("lat"), it.optDouble("lng")), it.optDouble("x"), it.l("plus"), it.i("n")) }) }
}
/** Oltiburchaklar: koeffitsiyent oshgani sari quyuqroq pushti, tanlangan zona chegarasi chizilgan */
private class HeatLayer(val h: Heat, val sel: Int?, val dark: Boolean) : Overlay() {
    private val v = android.graphics.Point(); private val at = GeoPoint(0.0, 0.0)
    private fun px(p: Projection, y: Double, x: Double): FloatArray { at.setCoords(y, x); p.toPixels(at, v); return floatArrayOf(v.x.toFloat(), v.y.toFloat()) }
    private fun ring(p: Projection, c: DoubleArray) = CORNERS.map { (a, b) -> px(p, c[0] + a * h.dy, c[1] + b * h.dx) }
    override fun draw(cv: Canvas, p: Projection) {
        val d = android.content.res.Resources.getSystem().displayMetrics.density
        h.cells.groupBy { it[2] }.forEach { (x, l) -> val path = android.graphics.Path(); l.forEach { c -> ring(p, c).forEachIndexed { i, q -> if (i == 0) path.moveTo(q[0], q[1]) else path.lineTo(q[0], q[1]) }; path.close() }
            cv.drawPath(path, Paint().apply { color = 0xF85BF5; alpha = ((if (dark) 40 else 28) + 178 * (x - 1).coerceIn(0.0, .85)).toInt() }) }
        if (sel != null) { val l = h.cells.filter { it[3].toInt() == sel }; val edge = HashMap<Set<Long>, Pair<FloatArray, FloatArray>>(); val key = { q: DoubleArray, k: Int -> val (a, b) = CORNERS[k]; Math.round((q[0] + a * h.dy) * 2000) * 10000000L + Math.round((q[1] + b * h.dx) * 2000) }
            l.forEach { c -> val r = ring(p, c); for (i in 0..5) { val k = setOf(key(c, i), key(c, (i + 1) % 6)); if (edge.remove(k) == null) edge[k] = r[i] to r[(i + 1) % 6] } }
            val q = paint(0xFFEA2FE6.toInt()).apply { style = Paint.Style.STROKE; strokeWidth = 2 * d; strokeCap = Paint.Cap.ROUND }; edge.values.forEach { (a, b) -> cv.drawLine(a[0], a[1], b[0], b[1], q) } }
    }
    private companion object { val CORNERS = listOf(1.0 to 0.0, .5 to 1.0, -.5 to 1.0, -1.0 to 0.0, -.5 to -1.0, .5 to -1.0) }
}
/** ⚡ 1.5x belgisi */
private fun bolt(c: Context, x: Double, big: Boolean): BitmapDrawable = icons.getOrPut("z$x$big") {
    val d = c.resources.displayMetrics.density * if (big) 1.25f else 1f; val t = paint(-1).apply { textSize = 13 * d; typeface = face(c, R.font.inter_semibold) }; val s = "${x}x"; val w = t.measureText(s) + 31 * d; val h = 25 * d; val b = Bitmap.createBitmap((w + 4 * d).toInt(), (h + 4 * d).toInt(), Bitmap.Config.ARGB_8888); val cv = Canvas(b); val o = 2 * d
    cv.drawRoundRect(o, o, o + w, o + h, h / 2, h / 2, paint(-1).apply { setShadowLayer(2 * d, 0f, d / 2, 0x40000000) }); cv.drawRoundRect(o + 1.5f * d, o + 1.5f * d, o + w - 1.5f * d, o + h - 1.5f * d, h / 2, h / 2, paint(BLUE)); glyph(cv, "bolt", o + 7 * d, o + 5.5f * d, 14 * d, -1); cv.drawText(s, o + 22 * d, o + h / 2 + 4.7f * d, t); BitmapDrawable(c.resources, b)
}
/** Tashqaridan yaqinlashtirish va joyga surish */
class MapCtl { internal var view: MapView? = null
    fun zoom(d: Int) { view?.let { if (d > 0) it.controller.zoomIn() else it.controller.zoomOut() } }
    fun go(la: Double, ln: Double, z: Double = 16.0) { view?.controller?.animateTo(GeoPoint(la, ln), z, 500L) } }

/**
 * OpenStreetMap xaritasi. fit o'zgarganda belgilar va yo'l ekranga sig'diriladi.
 */
@Composable fun OsmMap(modifier: Modifier, pins: List<Pin>, line: List<P> = emptyList(), pre: List<P> = emptyList(), fit: Any? = null, near: Double = 16.0, heat: Heat? = null, zone: Int? = null, onZone: ((Int) -> Unit)? = null, ctl: MapCtl? = null, low: androidx.compose.ui.unit.Dp = 0.dp, onPin: ((Pin) -> Unit)? = null, onTap: ((Double, Double) -> Unit)? = null, onCenter: ((Double, Double) -> Unit)? = null) {
    val tap by rememberUpdatedState(onTap); val pick by rememberUpdatedState(onZone); val hit by rememberUpdatedState(onPin); val dark = C.dark; val city = App.config?.optJSONArray("cities")?.optJSONObject(0); var view by remember { mutableStateOf<MapView?>(null) }; val last = remember { arrayOf<Any?>(Unit) }
    Box(modifier.clipToBounds()) {
        AndroidView({ c ->
            Configuration.getInstance().apply { userAgentValue = c.packageName; osmdroidBasePath = File(c.cacheDir, "osm"); osmdroidTileCache = File(c.cacheDir, "osm/tiles") }
            MapView(c).apply {
                setTileSource(Tiles(App.config?.s("tiles").orEmpty().ifEmpty { "https://tile.openstreetmap.org/{z}/{x}/{y}.png" }))
                setMultiTouchControls(true); isTilesScaledToDpi = true; minZoomLevel = 4.0; zoomController.setVisibility(CustomZoomButtonsController.Visibility.NEVER)
                controller.setZoom(13.0); controller.setCenter(GeoPoint(city?.optDouble("lat") ?: 41.3111, city?.optDouble("lng") ?: 69.2797)); view = this; ctl?.view = this
            }
        }, Modifier.matchParentSize(), onRelease = { it.onDetach() }) { m ->
            m.overlayManager.tilesOverlay.setColorFilter(if (dark) NIGHT else null); m.overlays.clear()
            m.overlays.add(MapEventsOverlay(object : MapEventsReceiver { override fun singleTapConfirmedHelper(p: GeoPoint): Boolean { tap?.invoke(p.latitude, p.longitude); return tap != null }; override fun longPressHelper(p: GeoPoint) = false }))
            val d = m.resources.displayMetrics.density
            if (heat != null) m.overlays.add(HeatLayer(heat, zone, dark))
            // pre: haydovchidan mijozgacha, kulrang
            listOf(pre to 0xFF8A8D94.toInt(), line to (if (App.role == "courier") INK else BLUE)).filter { it.first.size > 1 }.forEach { (l, k) -> listOf(0xE6FFFFFF.toInt() to 8f, k to 5f).forEach { (c, w) -> m.overlays.add(Polyline(m).apply { setPoints(l.map { GeoPoint(it.lat, it.lng) }); outlinePaint.color = c; outlinePaint.strokeWidth = w * d; outlinePaint.strokeCap = Paint.Cap.ROUND; outlinePaint.strokeJoin = Paint.Join.ROUND; setInfoWindow(null); setOnClickListener { _, _, _ -> false } }) } }
            if (heat != null) heat.zones.forEachIndexed { i, z -> m.overlays.add(Marker(m).apply { position = GeoPoint(z.at.lat, z.at.lng); icon = bolt(m.context, z.x, i == zone); setAnchor(Marker.ANCHOR_CENTER, Marker.ANCHOR_CENTER); setInfoWindow(null); setOnMarkerClickListener { _, _ -> pick?.invoke(i); true } }) }
            pins.filter { it.kind != "here" }.forEach { p -> m.overlays.add(Marker(m).apply { position = GeoPoint(p.lat, p.lng); icon = icon(m.context, p.kind); setAnchor(Marker.ANCHOR_CENTER, Marker.ANCHOR_CENTER); rotation = -p.heading; setInfoWindow(null); setOnMarkerClickListener { _, _ -> false } }) }
            pins.filter { it.label.isNotEmpty() || it.kind == "here" }.forEach { p -> m.overlays.add(Marker(m).apply { val b = bubble(m.context, p); position = GeoPoint(p.lat, p.lng); icon = b.d; setAnchor(Marker.ANCHOR_CENTER, b.y); setInfoWindow(null); setOnMarkerClickListener { _, _ -> hit?.invoke(p); hit != null } }) }
            if (last[0] != fit) { last[0] = fit
                val pts = ((line + pre).map { GeoPoint(it.lat, it.lng) } + pins.filter { it.kind in KEY || line.isEmpty() && fit != null && !it.kind.startsWith("cam") }.map { GeoPoint(it.lat, it.lng) })
                val go = { if (pts.size == 1) { m.controller.setZoom(near); m.controller.setCenter(pts[0]) } else if (pts.size > 1) { val bb = BoundingBox.fromGeoPointsSafe(pts); val up = bb.latitudeSpan * .22; m.zoomToBoundingBox(BoundingBox(bb.latNorth + up, bb.lonEast, bb.latSouth, bb.lonWest), false, ((if (pins.any { it.label.isNotEmpty() } || heat != null) 78 else 48) * d).toInt(), 17.0, null) } }
                if (m.isLayoutOccurred) m.post { go() } else m.addOnFirstLayoutListener { _, _, _, _, _ -> go() }
            }
            m.invalidate()
        }
        Txt("© OpenStreetMap", Modifier.align(Alignment.BottomStart).padding(bottom = low).padding(horizontal = 8.dp, vertical = 2.dp), 9.sp, color = if (dark) Color(0xFFC3C8D4) else Color(0xFF5A606C))
    }
    LaunchedEffect(view) { val m = view ?: return@LaunchedEffect; while (onCenter != null) { m.mapCenter.let { onCenter(it.latitude, it.longitude) }; kotlinx.coroutines.delay(12000) } }
    LifecycleResumeEffect(view) { view?.onResume(); onPauseOrDispose { view?.onPause() } }
}
