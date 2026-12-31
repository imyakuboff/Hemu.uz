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
import org.osmdroid.views.overlay.MapEventsOverlay
import org.osmdroid.views.overlay.Marker
import org.osmdroid.views.overlay.Polyline

/** Xaritadagi belgi. kind: "a" boshlanish, "b" tugash yoki mashina surati (t-taxi, t-black, t-van, t-moto) */
data class Pin(val lat: Double, val lng: Double, val kind: String, val heading: Float = 0f, val label: String = "", val sub: String = "")

fun carPin(x: org.json.JSONObject, code: String = x.s("code")): Pin? = if (x.isNull("lat")) null else Pin(x.optDouble("lat"), x.optDouble("lng"),
    when { x.s("kind") == "courier" || x.s("transport").let { it.isNotEmpty() && it != "car" } -> "t-moto"; code in listOf("business", "premier") -> "t-black"; code == "minivan" -> "t-van"; else -> "t-taxi" }, x.optDouble("heading", 0.0).toFloat())

/** Boshqaruv panelida ko'rsatilgan OpenStreetMap manzili ({z}/{x}/{y}) */
private class Tiles(val url: String) : OnlineTileSourceBase("yogo" + url.hashCode(), 1, 19, 256, ".png", arrayOf(url), "© OpenStreetMap", TileSourcePolicy(2, TileSourcePolicy.FLAG_NO_BULK or TileSourcePolicy.FLAG_NO_PREVENTIVE or TileSourcePolicy.FLAG_USER_AGENT_MEANINGFUL)) {
    override fun getTileURLString(i: Long): String = url.replace("{z}", "${MapTileIndex.getZoom(i)}").replace("{x}", "${MapTileIndex.getX(i)}").replace("{y}", "${MapTileIndex.getY(i)}").replace("{s}", "a")
}

/** Tungi xarita: kulrangga o'tkazib, teskari qilamiz va to'q ko'k tusga keltiramiz */
private val NIGHT = ColorMatrixColorFilter(ColorMatrix().apply { setSaturation(.15f); postConcat(ColorMatrix(floatArrayOf(-.72f, 0f, 0f, 0f, 200f, 0f, -.68f, 0f, 0f, 200f, 0f, 0f, -.62f, 0f, 206f, 0f, 0f, 0f, 1f, 0f))) })
private val icons = HashMap<String, BitmapDrawable>()
private fun icon(c: Context, k: String): BitmapDrawable = icons.getOrPut(k) {
    val d = c.resources.displayMetrics.density
    if (k == "a" || k == "b") { val s = (26 * d).toInt(); val b = Bitmap.createBitmap(s, s, Bitmap.Config.ARGB_8888); val cv = Canvas(b); val p = Paint(Paint.ANTI_ALIAS_FLAG); val r = s / 2f
        p.color = if (k == "a") 0xFF406FE5.toInt() else 0xFF14172B.toInt(); cv.drawCircle(r, r, r, p); p.color = if (k == "a") -1 else -1; cv.drawCircle(r, r, r * .42f, p); BitmapDrawable(c.resources, b)
    } else { val src = c.assets.open("cars/$k.webp").use { BitmapFactory.decodeStream(it) }; val h = (if (k == "t-moto") 36 else 46) * d; BitmapDrawable(c.resources, Bitmap.createScaledBitmap(src, (src.width * h / src.height).toInt(), h.toInt(), true)) }
}

private val bubbles = android.util.LruCache<String, BitmapDrawable>(16)
/** Belgi ustidagi yorliq: rangli kvadrat belgi va ikki qator matn */
private fun bubble(c: Context, p: Pin): BitmapDrawable = bubbles.get(p.kind + p.label + p.sub) ?: run {
    val d = c.resources.displayMetrics.density; val t = Paint(Paint.ANTI_ALIAS_FLAG).apply { textSize = 13 * d; color = 0xFF16181D.toInt(); typeface = android.graphics.Typeface.DEFAULT_BOLD }; val s = Paint(Paint.ANTI_ALIAS_FLAG).apply { textSize = 11 * d; color = 0xFF696F7B.toInt() }
    val name = android.text.TextUtils.ellipsize(p.label, android.text.TextPaint(t), 150 * d, android.text.TextUtils.TruncateAt.END).toString(); val w = maxOf(t.measureText(name), s.measureText(p.sub)) + 54 * d; val h = 42 * d
    val b = Bitmap.createBitmap(w.toInt() + 1, (h + 18 * d).toInt(), Bitmap.Config.ARGB_8888); val cv = Canvas(b); val q = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = -1; setShadowLayer(3 * d, 0f, d, 0x40000000) }
    cv.drawRoundRect(3 * d, 2 * d, w - 3 * d, h, 11 * d, 11 * d, q); q.clearShadowLayer(); q.color = if (p.kind == "a") 0xFF406FE5.toInt() else 0xFF14172B.toInt(); cv.drawRoundRect(8 * d, 7 * d, 36 * d, 35 * d, 8 * d, 8 * d, q)
    cv.save(); cv.translate(13 * d, 12 * d); cv.scale(18 * d / 24, 18 * d / 24); cv.drawPath(androidx.core.graphics.PathParser.createPathFromPathData(ICONS.getValue(if (p.kind == "a") "user" else "flag")), Paint(Paint.ANTI_ALIAS_FLAG).apply { style = Paint.Style.STROKE; strokeWidth = 2.2f; color = -1; strokeCap = Paint.Cap.ROUND; strokeJoin = Paint.Join.ROUND }); cv.restore()
    if (p.sub.isEmpty()) cv.drawText(name, 43 * d, 26 * d, t) else { cv.drawText(name, 43 * d, 19 * d, t); cv.drawText(p.sub, 43 * d, 33 * d, s) }
    BitmapDrawable(c.resources, b).also { bubbles.put(p.kind + p.label + p.sub, it) }
}

/**
 * OpenStreetMap xaritasi. fit o'zgarganda belgilar va yo'l ekranga sig'diriladi.
 */
@Composable fun OsmMap(modifier: Modifier, pins: List<Pin>, line: List<P> = emptyList(), fit: Any? = null, onTap: ((Double, Double) -> Unit)? = null, onCenter: ((Double, Double) -> Unit)? = null) {
    val tap by rememberUpdatedState(onTap); val dark = C.dark; val city = App.config?.optJSONArray("cities")?.optJSONObject(0); var view by remember { mutableStateOf<MapView?>(null) }; val last = remember { arrayOf<Any?>(Unit) }
    Box(modifier.clipToBounds()) {
        AndroidView({ c ->
            Configuration.getInstance().apply { userAgentValue = c.packageName; osmdroidBasePath = File(c.cacheDir, "osm"); osmdroidTileCache = File(c.cacheDir, "osm/tiles") }
            MapView(c).apply {
                setTileSource(Tiles(App.config?.s("tiles").orEmpty().ifEmpty { "https://tile.openstreetmap.org/{z}/{x}/{y}.png" }))
                setMultiTouchControls(true); isTilesScaledToDpi = true; minZoomLevel = 4.0; zoomController.setVisibility(CustomZoomButtonsController.Visibility.NEVER)
                controller.setZoom(13.0); controller.setCenter(GeoPoint(city?.optDouble("lat") ?: 41.3111, city?.optDouble("lng") ?: 69.2797)); view = this
            }
        }, Modifier.matchParentSize(), onRelease = { it.onDetach() }) { m ->
            m.overlayManager.tilesOverlay.setColorFilter(if (dark) NIGHT else null); m.overlays.clear()
            m.overlays.add(MapEventsOverlay(object : MapEventsReceiver { override fun singleTapConfirmedHelper(p: GeoPoint): Boolean { tap?.invoke(p.latitude, p.longitude); return tap != null }; override fun longPressHelper(p: GeoPoint) = false }))
            val d = m.resources.displayMetrics.density
            if (line.size > 1) listOf(0xFFFFFFFF.toInt() to 8f, 0xFF3F9A22.toInt() to 5f).forEach { (c, w) -> m.overlays.add(Polyline(m).apply { setPoints(line.map { GeoPoint(it.lat, it.lng) }); outlinePaint.color = c; outlinePaint.strokeWidth = w * d; outlinePaint.strokeCap = Paint.Cap.ROUND; outlinePaint.strokeJoin = Paint.Join.ROUND; setInfoWindow(null); setOnClickListener { _, _, _ -> false } }) }
            pins.forEach { p -> m.overlays.add(Marker(m).apply { position = GeoPoint(p.lat, p.lng); icon = icon(m.context, p.kind); setAnchor(Marker.ANCHOR_CENTER, Marker.ANCHOR_CENTER); rotation = -p.heading; setInfoWindow(null); setOnMarkerClickListener { _, _ -> false } }) }
            pins.filter { it.label.isNotEmpty() }.forEach { p -> m.overlays.add(Marker(m).apply { position = GeoPoint(p.lat, p.lng); icon = bubble(m.context, p); setAnchor(Marker.ANCHOR_CENTER, 1f); setInfoWindow(null); setOnMarkerClickListener { _, _ -> false } }) }
            if (last[0] != fit) { last[0] = fit
                val pts = (line.map { GeoPoint(it.lat, it.lng) } + pins.filter { it.kind == "a" || it.kind == "b" || line.isEmpty() && fit != null }.map { GeoPoint(it.lat, it.lng) })
                val go = { if (pts.size == 1) { m.controller.setZoom(16.0); m.controller.setCenter(pts[0]) } else if (pts.size > 1) m.zoomToBoundingBox(BoundingBox.fromGeoPointsSafe(pts), false, (64 * d).toInt(), 17.0, null) }
                if (m.isLayoutOccurred) m.post { go() } else m.addOnFirstLayoutListener { _, _, _, _, _ -> go() }
            }
            m.invalidate()
        }
        Txt("© OpenStreetMap", Modifier.align(Alignment.BottomStart).background(Color(0xCCFFFFFF)).padding(horizontal = 6.dp, vertical = 2.dp), 10.sp, color = Color(0xFF162438))
    }
    LaunchedEffect(view) { val m = view ?: return@LaunchedEffect; while (onCenter != null) { m.mapCenter.let { onCenter(it.latitude, it.longitude) }; kotlinx.coroutines.delay(12000) } }
    LifecycleResumeEffect(view) { view?.onResume(); onPauseOrDispose { view?.onPause() } }
}
