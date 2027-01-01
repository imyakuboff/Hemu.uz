package uz.yogo.app

import android.graphics.BitmapFactory
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.*
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.graphics.vector.addPathNodes
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.layout.layout
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Density
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.TextUnit
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

/** Ranglar: kulrang fon, oq kartalar, yorqin ko'k va yashil tugmalar */
class Colors(val dark: Boolean) {
    private val co = App.role == "courier" // kuryer: sariq tugmalar, iliq kulrang kartalar
    val client = !co // mijoz va haydovchi: to'yingan ko'k, yashil olib ketish belgisi
    val blue = Color(if (co) 0xFF3F60E3 else if (client) 0xFF0A5FE0 else 0xFF406FE5); val pickup = Color(0xFF0B9E74); val navy = Color(0xFF14172B); val yellow = Color(if (co) 0xFFFFE135 else 0xFFFEC50C); val cyan = if (co) blue else Color(0xFF38C8EA); val go = Color(0xFF3F9A22)
    val hero = Brush.linearGradient(listOf(Color(0xFF7440AE), Color(0xFF3F63D8), Color(0xFF137FA6)))
    /** Safar sarlavhasi: havo rangdan binafshaga; hamyon: ko'k */
    val ride = Brush.linearGradient(listOf(Color(0xFF1C7E9A), Color(0xFF4A5AA0), Color(0xFF6A3F9C)))
    val purse = Brush.verticalGradient(listOf(Color(0xFF5B93F2), Color(0xFF5A6BEB), Color(0xFF6A5BE8)))
    val chip = Brush.linearGradient(listOf(Color(0xFF9A5CF0), Color(0xFF5B7CF0), Color(0xFF38C0EA)))
    val page = if (dark) Color(0xFF0E1017) else Color(if (co) 0xFFEFEEEB else 0xFFF0F1F2)
    val card = if (dark) Color(0xFF1B1E29) else Color.White
    val soft = if (dark) Color(0xFF2A2E3C) else Color(if (co) 0xFFF5F4F2 else 0xFFF0F1F2)
    /** Tanlangan narsa chegarasi */
    val pick get() = if (co) ink else blue
    val softOn = if (dark) Color(0xFF2B3A66) else if (co) Color.White else Color(0xFFE4EBFC)
    val field = soft
    val ink = if (dark) Color(0xFFF2F3F7) else Color(0xFF16181D)
    val muted = if (dark) Color(0xFFA0A6B5) else Color(0xFF70757F)
    val line = if (dark) Color(0xFF333848) else Color(0xFFE3E5E9)
    val sand = if (dark) Color(0xFF3A3118) else Color(0xFFFFF3CF)
    val green = if (dark) Color(0xFF6BD255) else Color(0xFF2E8B1C)
    val greenSoft = if (dark) Color(0xFF1E3A1A) else Color(0xFFE2F5DD)
    val red = if (dark) Color(0xFFFF7B7F) else Color(0xFFD63A3F)
    val redSoft = if (dark) Color(0xFF40201F) else Color(0xFFFDECEC)
}
val LocalC = staticCompositionLocalOf { Colors(false) }
val C: Colors @Composable get() = LocalC.current

/** Inter (SIL Open Font License) */
val INTER = FontFamily(Font(R.font.inter_regular), Font(R.font.inter_medium, FontWeight.Medium), Font(R.font.inter_semibold, FontWeight.SemiBold), Font(R.font.inter_bold, FontWeight.Bold))
private val TYPE = Typography().run { val f = { t: TextStyle -> t.copy(fontFamily = INTER, letterSpacing = 0.sp) }
    Typography(f(displayLarge), f(displayMedium), f(displaySmall), f(headlineLarge), f(headlineMedium), f(headlineSmall), f(titleLarge), f(titleMedium), f(titleSmall), f(bodyLarge), f(bodyMedium), f(bodySmall), f(labelLarge), f(labelMedium), f(labelSmall)) }

@Composable fun YogoTheme(content: @Composable () -> Unit) {
    val dark = App.dark ?: isSystemInDarkTheme(); val c = remember(dark) { Colors(dark) }
    val s = (if (dark) darkColorScheme() else lightColorScheme()).copy(primary = c.blue, onPrimary = Color.White, background = c.page, surface = c.card, onSurface = c.ink, onBackground = c.ink, surfaceContainerLow = c.card, surfaceContainerHigh = c.card)
    val den = LocalDensity.current; val big = App.me?.b("simple_mode") == true // oddiy rejim: yirik harflar
    CompositionLocalProvider(LocalC provides c, LocalDensity provides Density(den.density, den.fontScale * if (big) 1.2f else 1f)) { MaterialTheme(colorScheme = s, typography = TYPE) { CompositionLocalProvider(LocalContentColor provides c.ink, content = content) } }
}

@Composable fun Txt(s: String, m: Modifier = Modifier, size: TextUnit = 15.sp, w: FontWeight = FontWeight.Normal, color: Color = Color.Unspecified, max: Int = Int.MAX_VALUE, align: TextAlign? = null) =
    Text(s, m, color = color, textAlign = align, fontSize = size, fontWeight = w, lineHeight = size * 1.32f, letterSpacing = 0.sp, maxLines = max, overflow = TextOverflow.Ellipsis)
@Composable fun H(s: String, m: Modifier = Modifier, size: TextUnit = 24.sp, color: Color = Color.Unspecified) = Txt(s, m, size, FontWeight.SemiBold, color)
@Composable fun Muted(s: String, m: Modifier = Modifier, size: TextUnit = 13.sp, max: Int = Int.MAX_VALUE) = Txt(s, m, size, color = C.muted, max = max)

private val vectors = HashMap<String, ImageVector>()
@Composable fun Ico(n: String, size: Dp = 22.dp, tint: Color = LocalContentColor.current, label: String? = null) {
    val v = vectors.getOrPut(n) { val b = ImageVector.Builder(n, 24.dp, 24.dp, 24f, 24f); SOLID[n]?.let { b.addPath(addPathNodes(it), PathFillType.EvenOdd, fill = SolidColor(Color.Black)).build() } ?: b.addPath(addPathNodes(ICONS.getValue(n)), stroke = SolidColor(Color.Black), strokeLineWidth = 1.8f, strokeLineCap = StrokeCap.Round, strokeLineJoin = StrokeJoin.Round).build() }
    Icon(v, label, Modifier.size(size), tint)
}

private val cars = HashMap<String, ImageBitmap>()
private val PIC = mapOf("courier" to "scooter", "moto" to "scooter", "small" to "bike", "medium" to "scooter", "big" to "van", "foot" to "bike", "car" to "economy")
private val PICS = setOf("economy", "comfort", "plus", "business", "premier", "minivan", "van", "truck", "scooter", "bike")
/** Mashina surati: klass, transport yoki posilka o'lchami kodi bo'yicha */
@Composable fun Car(code: String, m: Modifier) {
    val f = (PIC[code] ?: code).takeIf { it in PICS } ?: "economy"; val a = LocalContext.current.assets
    Image(cars.getOrPut(f) { a.open("cars/$f.webp").use { BitmapFactory.decodeStream(it) }.asImageBitmap() }, null, m, contentScale = ContentScale.Fit)
}

@Composable fun Btn(s: String, m: Modifier = Modifier, kind: String = "p", icon: String? = null, enabled: Boolean = true, on: () -> Unit) {
    val kind = if (kind == "p" && App.role == "courier") "y" else kind; val bg = when (kind) { "p" -> C.blue; "d" -> C.redSoft; "y" -> C.yellow; "g" -> C.go; else -> C.soft }; val fg = when (kind) { "p", "g" -> Color.White; "d" -> C.red; "y" -> C.navy; else -> C.ink }
    Button(on, m.heightIn(min = 52.dp), enabled, RoundedCornerShape(14.dp), ButtonDefaults.buttonColors(bg, fg, bg.copy(alpha = .5f), fg.copy(alpha = .6f)), contentPadding = PaddingValues(horizontal = 16.dp, vertical = 10.dp)) {
        if (icon != null) { Ico(icon, 20.dp); Spacer(Modifier.width(8.dp)) }; Txt(s, size = 16.sp, w = FontWeight.SemiBold)
    }
}
@Composable fun IcoBtn(n: String, label: String, m: Modifier = Modifier, bg: Color = C.card, tint: Color = C.ink, dot: Boolean = false, on: () -> Unit) =
    Surface(on, m.size(48.dp).semantics { contentDescription = label }, shape = if (n == "menu" && C.client) RoundedCornerShape(15.dp) else CircleShape, color = bg, contentColor = tint, shadowElevation = if (bg == C.card) 3.dp else 0.dp) { Box(contentAlignment = Alignment.Center) { Ico(n); if (dot) Box(Modifier.align(Alignment.TopEnd).padding(12.dp).size(9.dp).background(C.red, CircleShape)) } }
@Composable fun Tile(m: Modifier = Modifier, bg: Color = C.soft, pad: Dp = 16.dp, on: (() -> Unit)? = null, content: @Composable ColumnScope.() -> Unit) =
    Column(m.clip(RoundedCornerShape(16.dp)).background(bg).then(if (on != null) Modifier.clickable(role = Role.Button, onClick = on) else Modifier).padding(pad), content = content)
@Composable fun Chip(s: String, sel: Boolean = false, m: Modifier = Modifier, on: () -> Unit) =
    Surface(on, m.heightIn(min = 44.dp), shape = RoundedCornerShape(12.dp), color = if (sel) C.softOn else C.card, contentColor = C.ink, border = BorderStroke(if (sel) 2.dp else 1.dp, if (sel) C.pick else C.line)) { Box(Modifier.padding(horizontal = 14.dp), contentAlignment = Alignment.Center) { Txt(s, size = 14.sp, w = FontWeight.Medium) } }
@Composable fun Tag(s: String, bg: Color = C.soft, fg: Color = C.ink) = Txt(s, Modifier.background(bg, RoundedCornerShape(8.dp)).padding(horizontal = 9.dp, vertical = 3.dp), 12.sp, FontWeight.SemiBold, fg)
@Composable fun Field(v: String, label: String, m: Modifier = Modifier, type: KeyboardType = KeyboardType.Text, lines: Int = 1, on: (String) -> Unit) =
    OutlinedTextField(v, on, m.fillMaxWidth(), label = { Text(label, letterSpacing = 0.sp, maxLines = 1, overflow = TextOverflow.Ellipsis) }, singleLine = lines == 1, minLines = lines, keyboardOptions = KeyboardOptions(keyboardType = type), shape = RoundedCornerShape(14.dp), textStyle = TextStyle(fontSize = 16.sp, color = C.ink, fontFamily = INTER),
        colors = OutlinedTextFieldDefaults.colors(focusedContainerColor = C.card, unfocusedContainerColor = C.field, focusedBorderColor = C.blue, unfocusedBorderColor = Color.Transparent, focusedLabelColor = C.blue, unfocusedLabelColor = C.muted))
@Composable fun Toggle(s: String, v: Boolean, sub: String = "", on: (Boolean) -> Unit) = Row(Modifier.fillMaxWidth().heightIn(min = 52.dp), verticalAlignment = Alignment.CenterVertically) {
    Column(Modifier.weight(1f)) { Txt(s, w = FontWeight.Medium); if (sub.isNotEmpty()) Muted(sub) }; Switch(v, on, Modifier.semantics { contentDescription = s }, colors = SwitchDefaults.colors(checkedTrackColor = C.blue, uncheckedTrackColor = if (C.client) (if (C.dark) C.line else Color(0xFFC3C6CC)) else C.field, uncheckedBorderColor = if (C.client) Color.Transparent else C.muted, uncheckedThumbColor = if (C.client) Color.White else C.muted))
}
@Composable fun KV(k: String, v: String, strong: Boolean = false) = Row(Modifier.fillMaxWidth().padding(vertical = 4.dp)) { Txt(k, Modifier.weight(1f), color = C.muted); Txt(v, w = if (strong) FontWeight.Bold else FontWeight.Normal) }
@Composable fun Dot(end: Boolean) = if (!C.client) Ico(if (end) "end" else "hail", 20.dp, C.ink) else
    Box(Modifier.size(30.dp).background(if (end) C.soft else C.pickup, RoundedCornerShape(if (end) 15.dp else 9.dp)), Alignment.Center) { Ico(if (end) "flags" else "man", if (end) 20.dp else 18.dp, if (end) C.ink else Color.White) }
/** Oq karta */
@Composable fun Card(m: Modifier = Modifier, pad: Dp = 16.dp, gap: Dp = 10.dp, content: @Composable ColumnScope.() -> Unit) = Column(m.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(C.card).padding(pad), Arrangement.spacedBy(gap), content = content)
/** Bo'lakli tanlagich */
@Composable fun Segment(items: List<Pair<String, String>>, sel: String, on: (String) -> Unit) = Row(Modifier.fillMaxWidth().background(C.soft, RoundedCornerShape(14.dp)).padding(4.dp)) { items.forEach { (k, n) -> Box(Modifier.weight(1f).height(44.dp).clip(RoundedCornerShape(11.dp)).background(if (k == sel) (if (C.dark) C.softOn else C.card) else Color.Transparent).clickable(role = Role.Tab) { on(k) }, Alignment.Center) { Txt(T(n), size = 14.sp, w = FontWeight.Medium, color = if (k == sel) C.ink else C.muted, max = 1) } } }
@Composable fun Stop(p: P, end: Boolean) = Row(Modifier.padding(vertical = 5.dp), verticalAlignment = Alignment.CenterVertically) { Dot(end); Spacer(Modifier.width(12.dp)); Txt(p.title, max = 2) }
@Composable fun Kpi(k: String, v: String, m: Modifier = Modifier, bg: Color = C.soft) = Tile(m, bg, 14.dp) { Muted(k); H(v, size = 20.sp) }
/** O'zbekiston raqami: hudud | raqam | bayroq. Tanib bo'lmasa bitta qutida */
@Composable fun Plate(s: String, bg: Color = if (C.dark) C.page else C.card) {
    val m = Regex("^(\\d{2})\\s*([A-Z]?)\\s*(\\d{3})\\s*([A-Z]{2,3})$").find(s.uppercase().trim()); val box = Modifier.background(bg, RoundedCornerShape(8.dp)).height(36.dp)
    if (m == null) return Box(box.padding(horizontal = 10.dp), Alignment.Center) { Txt(s, size = 17.sp, w = FontWeight.SemiBold, max = 1) }
    val (reg, a, n, z) = m.destructured
    Row(box.semantics(true) { contentDescription = s }, verticalAlignment = Alignment.CenterVertically) {
        Txt(reg, Modifier.padding(horizontal = 7.dp), 14.sp, FontWeight.Medium); Box(Modifier.width(1.dp).fillMaxHeight().background(C.line))
        Row(Modifier.padding(horizontal = 7.dp), Arrangement.spacedBy(3.dp), Alignment.CenterVertically) { if (a.isNotEmpty()) Txt(a, size = 14.sp, w = FontWeight.Medium); Txt(n, size = 21.sp, w = FontWeight.SemiBold); Txt(z, size = 14.sp, w = FontWeight.Medium) }
        Column(Modifier.padding(end = 7.dp), horizontalAlignment = Alignment.CenterHorizontally) { Column(Modifier.size(15.dp, 9.dp).clip(RoundedCornerShape(1.dp))) { listOf(0xFF1EB5E5, 0xFFF4F4F4, 0xFF2FAE4E).forEach { Box(Modifier.fillMaxWidth().weight(1f).background(Color(it))) } }; Txt("UZ", size = 8.sp, w = FontWeight.Medium) }
    }
}
/** Ikki manzil: kulrang doiradagi belgilar, orasida punktir */
@Composable fun Way(from: String, stops: List<String>, to: String?, small: Boolean = false, more: (@Composable () -> Unit)? = null) = Column { val all = listOf(from) + stops + listOfNotNull(to); val ink = C.muted; val w = if (!small) 38.dp else if (C.client) 30.dp else 20.dp; val at = w / 2; val y0 = if (!small) 44.dp else if (C.client) 38.dp else 30.dp
    all.forEachIndexed { i, x -> val last = i == all.lastIndex && to != null; val go = i < all.lastIndex
        Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min)) {
            Box(Modifier.width(w).fillMaxHeight().drawBehind { if (go) drawLine(ink.copy(alpha = .55f), Offset(at.toPx(), y0.toPx()), Offset(at.toPx(), size.height - 2.dp.toPx()), 1.2.dp.toPx(), pathEffect = PathEffect.dashPathEffect(floatArrayOf(4.dp.toPx(), 3.dp.toPx()))) }) {
                if (small) Box(Modifier.padding(top = if (C.client) 5.dp else 8.dp)) { Dot(last) } else Box(Modifier.size(38.dp).background(C.soft, CircleShape), Alignment.Center) { Dot(last) } }
            Column(Modifier.padding(start = 14.dp, bottom = if (go) 14.dp else 0.dp)) { Txt(T(if (last) "Qayerga" else if (i == 0) "Qayerdan" else "To‘xtash joyi"), size = 13.sp, color = C.muted); Txt(x, size = 16.sp, max = 2); if (i == 0) more?.invoke() } } }
}
/** Mijozda: yashil va kulrang belgi, orasida ingichka chiziq, faqat manzil matni */
@Composable fun Path2(from: String, stops: List<String>, to: String?) = Column { val all = listOf(from) + stops + listOfNotNull(to); val line = C.line
    all.forEachIndexed { i, x -> val go = i < all.lastIndex; Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min)) {
        Box(Modifier.width(30.dp).fillMaxHeight().drawBehind { if (go) drawLine(line, Offset(15.dp.toPx(), 30.dp.toPx()), Offset(15.dp.toPx(), size.height), 1.5.dp.toPx()) }) { Dot(i == all.lastIndex && to != null) }
        Txt(x, Modifier.padding(start = 16.dp, top = 4.dp, bottom = if (go) 20.dp else 4.dp), 16.sp, max = 2) } } }
/** Oynaning tepaga chiqib, xarita ustiga tushib turgan qismi */
val LAP = 22.dp
fun Modifier.lap() = layout { m, c -> val up = LAP.roundToPx(); val p = m.measure(c.copy(maxHeight = if (c.hasBoundedHeight) c.maxHeight + up else c.maxHeight)); layout(p.width, (p.height - up).coerceAtLeast(0)) { p.place(0, -up) } }

/** Kulrang doirada belgi, ikki qator matn, o'ngda qiymat yoki strelka */
@Composable fun Line2(icon: String, a: String, b: String = "", v: String = "", tint: Color = C.ink, on: (() -> Unit)? = null) = Row(Modifier.fillMaxWidth().then(if (on != null) Modifier.clickable(role = Role.Button, onClick = on) else Modifier).padding(vertical = 5.dp), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) {
    Box(Modifier.size(38.dp).background(C.soft, CircleShape), Alignment.Center) { Ico(icon, 20.dp, tint) }; Column(Modifier.weight(1f)) { Txt(a, size = 16.sp); if (b.isNotEmpty()) Muted(b) }; if (v.isNotEmpty()) Txt(v, size = 16.sp, w = FontWeight.SemiBold) else if (on != null) Ico("next", 18.dp)
}
/** Soyasiz doira tugma */
@Composable fun Round(icon: String, label: String, m: Modifier = Modifier, size: Dp = 44.dp, ico: Dp = 20.dp, bg: Color = C.soft, tint: Color = C.ink, on: () -> Unit) = Box(m.size(size).clip(CircleShape).background(bg).clickable(role = Role.Button, onClick = on).semantics { contentDescription = label }, Alignment.Center) { Ico(icon, ico, tint) }
/** Ko'k belgi, nom va o'ngda qiymat, strelka yoki tumbler: tafsilotlar ro'yxati */
@Composable fun Go(icon: String, s: String, v: String = "", sub: String = "", tint: Color = C.blue, tail: (@Composable () -> Unit)? = null, on: () -> Unit) = Row(Modifier.fillMaxWidth().heightIn(min = 60.dp).clickable(role = Role.Button, onClick = on).padding(horizontal = 16.dp, vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) {
    if (icon.isNotEmpty()) { Ico(icon, 24.dp, tint); Spacer(Modifier.width(18.dp)) }; Column(Modifier.weight(1f)) { Txt(s, size = 16.sp, color = if (tint == C.red) C.red else Color.Unspecified, max = 2); if (sub.isNotEmpty()) Muted(sub, size = 14.sp) }; if (v.isNotEmpty()) Txt(v, Modifier.padding(start = 10.dp).widthIn(max = 150.dp), 15.sp, color = if (tail != null) C.ink else C.muted, max = 1); Spacer(Modifier.width(8.dp)); if (tail != null) tail() else Ico("next", 18.dp)
}
/** Aylana ko'rsatkichli kichik karta */
@Composable fun Ring(icon: String, tint: Color, part: Float, mid: String, a: String, b: String, tag: String, on: () -> Unit) = Column(Modifier.width(124.dp).clip(RoundedCornerShape(16.dp)).background(C.soft).clickable(role = Role.Button, onClick = on).padding(10.dp), horizontalAlignment = Alignment.CenterHorizontally) {
    Box(Modifier.size(78.dp), Alignment.Center) { val bg = if (C.dark) Color(0xFF454B5E) else Color(0xFFD5D7DC)
        androidx.compose.foundation.Canvas(Modifier.fillMaxSize().padding(top = 8.dp, start = 4.dp, end = 4.dp)) { val st = androidx.compose.ui.graphics.drawscope.Stroke(4.dp.toPx(), cap = StrokeCap.Round); drawArc(bg, -60f, 300f, false, style = st); if (part > 0) drawArc(tint, -60f, 300f * part.coerceIn(0f, 1f), false, style = st) }
        Box(Modifier.align(Alignment.TopCenter).size(24.dp).background(tint, CircleShape), Alignment.Center) { Ico(icon, 15.dp, Color.White) }; Txt(mid, Modifier.padding(top = 8.dp), 15.sp, FontWeight.Medium, max = 1) }
    Txt(a, Modifier.padding(top = 4.dp), 12.sp, color = C.muted, max = 1); Txt(b, size = 13.sp, w = FontWeight.Medium, max = 1); Txt(tag, Modifier.padding(top = 5.dp).fillMaxWidth().background(C.card, RoundedCornerShape(8.dp)).padding(vertical = 3.dp), 12.sp, FontWeight.Medium, max = 1, align = TextAlign.Center)
}
/** Narx oshgan belgisi */
@Composable fun Bolt(x: Double, big: Boolean = false) = Row(Modifier.background(C.blue, RoundedCornerShape(20.dp)).padding(horizontal = if (big) 11.dp else 7.dp, vertical = if (big) 5.dp else 2.dp), Arrangement.spacedBy(3.dp), Alignment.CenterVertically) { Ico("bolt", if (big) 18.dp else 12.dp, Color.White); Txt("${x}x", size = if (big) 18.sp else 12.sp, w = FontWeight.SemiBold, color = Color.White) }

/** Sarlavhali, aylanadigan sahifa. plain: bo'limlar o'z kartalarida; hero: gradientli yuqori qism */
@Composable fun Page(title: String, back: (() -> Unit)? = null, tools: @Composable RowScope.() -> Unit = {}, plain: Boolean = false, hero: (@Composable ColumnScope.() -> Unit)? = null, content: @Composable ColumnScope.() -> Unit) =
    Column(Modifier.fillMaxSize().background(C.page).imePadding()) {
        CompositionLocalProvider(LocalContentColor provides if (hero != null) Color.White else C.ink) {
            Column(if (hero != null) Modifier.background(C.purse) else Modifier.background(C.card)) {
                Box(Modifier.fillMaxWidth().statusBarsPadding().padding(horizontal = 6.dp, vertical = 6.dp).heightIn(min = 48.dp), Alignment.Center) {
                    if (back != null) IcoBtn("back", T("Orqaga"), Modifier.align(Alignment.CenterStart), Color.Transparent, LocalContentColor.current, on = back); if (back != null) Txt(title, Modifier.padding(horizontal = 52.dp), 18.sp, FontWeight.Medium, max = 1) else Txt(title, Modifier.align(Alignment.CenterStart).padding(start = 12.dp, end = 170.dp), 18.sp, FontWeight.Medium, max = 2); Row(Modifier.align(Alignment.CenterEnd), content = tools)
                }
                if (hero != null) Column(Modifier.fillMaxWidth().padding(start = 18.dp, end = 18.dp, top = 8.dp, bottom = 40.dp), horizontalAlignment = Alignment.CenterHorizontally, content = hero)
            }
        }
        Column(Modifier.fillMaxSize().then(if (hero != null) Modifier.layout { m, c -> val up = 22.dp.roundToPx(); val p = m.measure(c.copy(maxHeight = c.maxHeight + up)); layout(p.width, p.height - up) { p.place(0, -up) } }.clip(RoundedCornerShape(topStart = 24.dp, topEnd = 24.dp)).background(C.page) else Modifier).verticalScroll(rememberScrollState()).navigationBarsPadding().padding(horizontal = if (plain) 10.dp else 0.dp, vertical = 10.dp)) {
            if (plain) Column(verticalArrangement = Arrangement.spacedBy(10.dp), content = content) else Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp)).background(C.card).padding(18.dp), Arrangement.spacedBy(14.dp), content = content)
        }
    }

/** Pastdan chiqadigan oyna */
@OptIn(ExperimentalMaterial3Api::class)
@Composable fun Sheet(title: String, close: () -> Unit, content: @Composable ColumnScope.() -> Unit) = if (C.client)
    ModalBottomSheet(close, sheetState = rememberModalBottomSheetState(true), containerColor = C.page, contentColor = C.ink, dragHandle = null, shape = RoundedCornerShape(topStart = 28.dp, topEnd = 28.dp)) {
        Box(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 12.dp), Alignment.Center) { Txt(title, Modifier.padding(horizontal = 48.dp), 18.sp, FontWeight.Medium, max = 1); Round("x", T("Yopish"), Modifier.align(Alignment.CenterEnd), 36.dp, 18.dp, C.line, on = close) }
        Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(28.dp)).background(C.card).verticalScroll(rememberScrollState()).imePadding().padding(horizontal = 18.dp, vertical = 16.dp).navigationBarsPadding(), Arrangement.spacedBy(12.dp), content = content)
    } else
    ModalBottomSheet(close, sheetState = rememberModalBottomSheetState(true), containerColor = C.card, contentColor = C.ink) {
        Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).imePadding().padding(start = 18.dp, end = 18.dp, bottom = 24.dp), Arrangement.spacedBy(12.dp)) { H(title, size = 21.sp); content() }
    }
@Composable fun Ask(title: String, yes: String, close: () -> Unit, danger: Boolean = false, on: () -> Unit) = AlertDialog(close, { Btn(yes, kind = if (danger) "d" else "p") { close(); on() } }, dismissButton = { Btn(T("Yo‘q"), kind = "s", on = close) }, title = { Txt(title, size = 18.sp, w = FontWeight.SemiBold) }, containerColor = C.card)

/** Bitta seriyali ustunli grafik: qiymati ustida, tanlangani rangli. Yonga suriladi. on berilsa tanlashni ekran boshqaradi */
class Bar(val a: String, val b: String, val v: Long, val off: Boolean = false)
@Composable fun Bars(rows: List<Bar>, at: Int = rows.lastIndex, on: ((Int) -> Unit)? = null) {
    if (rows.isEmpty()) return Muted(T("Hali yo‘q")); var own by remember(rows.size) { mutableIntStateOf(rows.lastIndex) }; val sel = if (on != null) at else own; val max = rows.maxOf { it.v }.coerceAtLeast(1); val st = rememberScrollState(); LaunchedEffect(rows.size) { st.scrollTo(st.maxValue) }
    Row(Modifier.fillMaxWidth().horizontalScroll(st), Arrangement.spacedBy(6.dp, Alignment.CenterHorizontally), Alignment.Bottom) { rows.forEachIndexed { i, r ->
        Column(Modifier.width(80.dp).clip(RoundedCornerShape(10.dp)).clickable { if (on != null) on(i) else own = i }.semantics(true) { contentDescription = "${r.a} ${r.b}: ${som(r.v)}" }, horizontalAlignment = Alignment.CenterHorizontally) {
            Txt(som(r.v).substringBeforeLast('\u00a0'), size = 13.sp, color = if (i == sel) C.ink else C.muted, max = 1); Spacer(Modifier.height(7.dp))
            Box(Modifier.fillMaxWidth().height((100f * r.v.coerceAtLeast(0) / max).dp.coerceAtLeast(6.dp)).background(if (i == sel) C.cyan else if (C.dark) Color(0xFF4A5062) else Color(0xFFD0D1D6), RoundedCornerShape(if (r.v * 6 < max) 3.dp else 10.dp)))
            Txt(r.a, Modifier.padding(top = 10.dp), 14.sp, FontWeight.Normal, if (i == sel) C.ink else C.muted, 1); if (r.b.isNotEmpty()) Txt(r.b, size = 13.sp, color = if (r.off) C.red.copy(alpha = if (i == sel) 1f else .65f) else if (i == sel) C.ink else C.muted) } } }
}

@Composable fun statusTag(s: String) = when (s) {
    "scheduled" -> Tag(T("Rejalashtirilgan")); "searching" -> Tag(T("Qidirilmoqda"), C.sand); "accepted" -> Tag(T("Yo‘lda"), C.blue, Color.White); "arrived" -> Tag(T("Yetib keldi"), C.blue, Color.White)
    "started" -> Tag(T("Safarda"), C.blue, Color.White); "done" -> Tag(T("Yakunlandi"), fg = C.green); "cancelled" -> Tag(T("Bekor qilingan"), C.redSoft, C.red); else -> Tag(T("Mashina topilmadi"), C.redSoft, C.red)
}
