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
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Density
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.TextUnit
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

/** Ranglar: kulrang fon, oq kartalar, yorqin ko'k va yashil tugmalar */
class Colors(val dark: Boolean) {
    val blue = Color(0xFF406FE5); val navy = Color(0xFF14172B); val yellow = Color(0xFFFEC50C); val cyan = Color(0xFF32BBFF); val go = Color(0xFF2E8B1C)
    val hero = Brush.linearGradient(listOf(Color(0xFF7440AE), Color(0xFF3F63D8), Color(0xFF137FA6)))
    val page = if (dark) Color(0xFF0E1017) else Color(0xFFF0F1F2)
    val card = if (dark) Color(0xFF1B1E29) else Color.White
    val soft = if (dark) Color(0xFF2A2E3C) else Color(0xFFF0F1F2)
    val softOn = if (dark) Color(0xFF2B3A66) else Color(0xFFE4EBFC)
    val field = soft
    val ink = if (dark) Color(0xFFF2F3F7) else Color(0xFF16181D)
    val muted = if (dark) Color(0xFFA0A6B5) else Color(0xFF696F7B)
    val line = if (dark) Color(0xFF333848) else Color(0xFFE3E5E9)
    val sand = if (dark) Color(0xFF3A3118) else Color(0xFFFFF3CF)
    val green = if (dark) Color(0xFF6BD255) else Color(0xFF2E8B1C)
    val greenSoft = if (dark) Color(0xFF1E3A1A) else Color(0xFFE2F5DD)
    val red = if (dark) Color(0xFFFF7B7F) else Color(0xFFD63A3F)
    val redSoft = if (dark) Color(0xFF40201F) else Color(0xFFFDECEC)
}
val LocalC = staticCompositionLocalOf { Colors(false) }
val C: Colors @Composable get() = LocalC.current

@Composable fun YogoTheme(content: @Composable () -> Unit) {
    val dark = App.dark ?: isSystemInDarkTheme(); val c = remember(dark) { Colors(dark) }
    val s = (if (dark) darkColorScheme() else lightColorScheme()).copy(primary = c.blue, onPrimary = Color.White, background = c.page, surface = c.card, onSurface = c.ink, onBackground = c.ink, surfaceContainerLow = c.card, surfaceContainerHigh = c.card)
    val den = LocalDensity.current; val big = App.me?.b("simple_mode") == true // oddiy rejim: yirik harflar
    CompositionLocalProvider(LocalC provides c, LocalDensity provides Density(den.density, den.fontScale * if (big) 1.2f else 1f)) { MaterialTheme(colorScheme = s) { CompositionLocalProvider(LocalContentColor provides c.ink, content = content) } }
}

@Composable fun Txt(s: String, m: Modifier = Modifier, size: TextUnit = 15.sp, w: FontWeight = FontWeight.Normal, color: Color = Color.Unspecified, max: Int = Int.MAX_VALUE) =
    Text(s, m, color = color, fontSize = size, fontWeight = w, lineHeight = size * 1.32f, letterSpacing = 0.sp, maxLines = max, overflow = TextOverflow.Ellipsis)
@Composable fun H(s: String, m: Modifier = Modifier, size: TextUnit = 24.sp, color: Color = Color.Unspecified) = Txt(s, m, size, FontWeight.Bold, color)
@Composable fun Muted(s: String, m: Modifier = Modifier, size: TextUnit = 13.sp, max: Int = Int.MAX_VALUE) = Txt(s, m, size, color = C.muted, max = max)

private val vectors = HashMap<String, ImageVector>()
@Composable fun Ico(n: String, size: Dp = 22.dp, tint: Color = LocalContentColor.current, label: String? = null) {
    val v = vectors.getOrPut(n) { ImageVector.Builder(n, 24.dp, 24.dp, 24f, 24f).addPath(addPathNodes(ICONS.getValue(n)), stroke = SolidColor(Color.Black), strokeLineWidth = 1.8f, strokeLineCap = StrokeCap.Round, strokeLineJoin = StrokeJoin.Round).build() }
    Icon(v, label, Modifier.size(size), tint)
}

private val cars = HashMap<String, ImageBitmap>()
private val PIC = mapOf("courier" to "scooter", "moto" to "scooter", "small" to "bike", "medium" to "scooter", "big" to "van", "foot" to "bike", "car" to "economy")
private val PICS = setOf("economy", "comfort", "plus", "business", "premier", "minivan", "van", "scooter", "bike")
/** Mashina surati: klass, transport yoki posilka o'lchami kodi bo'yicha */
@Composable fun Car(code: String, m: Modifier) {
    val f = (PIC[code] ?: code).takeIf { it in PICS } ?: "economy"; val a = LocalContext.current.assets
    Image(cars.getOrPut(f) { a.open("cars/$f.webp").use { BitmapFactory.decodeStream(it) }.asImageBitmap() }, null, m, contentScale = ContentScale.Fit)
}

@Composable fun Btn(s: String, m: Modifier = Modifier, kind: String = "p", icon: String? = null, enabled: Boolean = true, on: () -> Unit) {
    val bg = when (kind) { "p" -> C.blue; "d" -> C.redSoft; "y" -> C.yellow; "g" -> C.go; else -> C.soft }; val fg = when (kind) { "p", "g" -> Color.White; "d" -> C.red; "y" -> C.navy; else -> C.ink }
    Button(on, m.heightIn(min = 52.dp), enabled, RoundedCornerShape(14.dp), ButtonDefaults.buttonColors(bg, fg, bg.copy(alpha = .5f), fg.copy(alpha = .6f)), contentPadding = PaddingValues(horizontal = 16.dp, vertical = 10.dp)) {
        if (icon != null) { Ico(icon, 20.dp); Spacer(Modifier.width(8.dp)) }; Txt(s, size = 16.sp, w = FontWeight.SemiBold)
    }
}
@Composable fun IcoBtn(n: String, label: String, m: Modifier = Modifier, bg: Color = C.card, tint: Color = C.ink, dot: Boolean = false, on: () -> Unit) =
    Surface(on, m.size(48.dp).semantics { contentDescription = label }, shape = CircleShape, color = bg, contentColor = tint, shadowElevation = if (bg == C.card) 3.dp else 0.dp) { Box(contentAlignment = Alignment.Center) { Ico(n); if (dot) Box(Modifier.align(Alignment.TopEnd).padding(12.dp).size(9.dp).background(C.red, CircleShape)) } }
@Composable fun Tile(m: Modifier = Modifier, bg: Color = C.soft, pad: Dp = 16.dp, on: (() -> Unit)? = null, content: @Composable ColumnScope.() -> Unit) =
    Column(m.clip(RoundedCornerShape(16.dp)).background(bg).then(if (on != null) Modifier.clickable(role = Role.Button, onClick = on) else Modifier).padding(pad), content = content)
@Composable fun Chip(s: String, sel: Boolean = false, m: Modifier = Modifier, on: () -> Unit) =
    Surface(on, m.heightIn(min = 44.dp), shape = RoundedCornerShape(12.dp), color = if (sel) C.softOn else C.card, contentColor = C.ink, border = BorderStroke(if (sel) 2.dp else 1.dp, if (sel) C.blue else C.line)) { Box(Modifier.padding(horizontal = 14.dp), contentAlignment = Alignment.Center) { Txt(s, size = 14.sp, w = FontWeight.Medium) } }
@Composable fun Tag(s: String, bg: Color = C.soft, fg: Color = C.ink) = Txt(s, Modifier.background(bg, RoundedCornerShape(8.dp)).padding(horizontal = 9.dp, vertical = 3.dp), 12.sp, FontWeight.SemiBold, fg)
@Composable fun Field(v: String, label: String, m: Modifier = Modifier, type: KeyboardType = KeyboardType.Text, lines: Int = 1, on: (String) -> Unit) =
    OutlinedTextField(v, on, m.fillMaxWidth(), label = { Text(label, letterSpacing = 0.sp, maxLines = 1, overflow = TextOverflow.Ellipsis) }, singleLine = lines == 1, minLines = lines, keyboardOptions = KeyboardOptions(keyboardType = type), shape = RoundedCornerShape(14.dp), textStyle = TextStyle(fontSize = 16.sp, color = C.ink),
        colors = OutlinedTextFieldDefaults.colors(focusedContainerColor = C.card, unfocusedContainerColor = C.field, focusedBorderColor = C.blue, unfocusedBorderColor = Color.Transparent, focusedLabelColor = C.blue, unfocusedLabelColor = C.muted))
@Composable fun Toggle(s: String, v: Boolean, sub: String = "", on: (Boolean) -> Unit) = Row(Modifier.fillMaxWidth().heightIn(min = 52.dp), verticalAlignment = Alignment.CenterVertically) {
    Column(Modifier.weight(1f)) { Txt(s, w = FontWeight.Medium); if (sub.isNotEmpty()) Muted(sub) }; Switch(v, on, Modifier.semantics { contentDescription = s }, colors = SwitchDefaults.colors(checkedTrackColor = C.blue, uncheckedTrackColor = C.field, uncheckedBorderColor = C.muted, uncheckedThumbColor = C.muted))
}
@Composable fun KV(k: String, v: String, strong: Boolean = false) = Row(Modifier.fillMaxWidth().padding(vertical = 4.dp)) { Txt(k, Modifier.weight(1f), color = C.muted); Txt(v, w = if (strong) FontWeight.Bold else FontWeight.Normal) }
@Composable fun Dot(end: Boolean) = Ico(if (end) "flag" else "user", 20.dp, C.ink)
/** Oq karta */
@Composable fun Card(m: Modifier = Modifier, pad: Dp = 16.dp, gap: Dp = 10.dp, content: @Composable ColumnScope.() -> Unit) = Column(m.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(C.card).padding(pad), Arrangement.spacedBy(gap), content = content)
/** Bo'lakli tanlagich */
@Composable fun Segment(items: List<Pair<String, String>>, sel: String, on: (String) -> Unit) = Row(Modifier.fillMaxWidth().background(C.soft, RoundedCornerShape(14.dp)).padding(4.dp)) { items.forEach { (k, n) -> Box(Modifier.weight(1f).height(44.dp).clip(RoundedCornerShape(11.dp)).background(if (k == sel) (if (C.dark) C.softOn else C.card) else Color.Transparent).clickable(role = Role.Tab) { on(k) }, Alignment.Center) { Txt(T(n), size = 14.sp, w = FontWeight.Medium, color = if (k == sel) C.ink else C.muted, max = 1) } } }
@Composable fun Stop(p: P, end: Boolean) = Row(Modifier.padding(vertical = 5.dp), verticalAlignment = Alignment.CenterVertically) { Dot(end); Spacer(Modifier.width(12.dp)); Txt(p.title, max = 2) }
@Composable fun Kpi(k: String, v: String, m: Modifier = Modifier, bg: Color = C.soft) = Tile(m, bg, 14.dp) { Muted(k); H(v, size = 20.sp) }
@Composable fun Plate(s: String) = Txt(s, Modifier.background(C.card, RoundedCornerShape(8.dp)).border(1.dp, C.muted, RoundedCornerShape(8.dp)).padding(horizontal = 10.dp, vertical = 3.dp), 18.sp, FontWeight.Bold)

/** Sarlavhali, aylanadigan sahifa. plain: bo'limlar o'z kartalarida; hero: gradientli yuqori qism */
@Composable fun Page(title: String, back: (() -> Unit)? = null, tools: @Composable RowScope.() -> Unit = {}, plain: Boolean = false, hero: (@Composable ColumnScope.() -> Unit)? = null, content: @Composable ColumnScope.() -> Unit) =
    Column(Modifier.fillMaxSize().background(C.page).imePadding()) {
        CompositionLocalProvider(LocalContentColor provides if (hero != null) Color.White else C.ink) {
            Column(if (hero != null) Modifier.background(C.hero) else Modifier.background(C.card)) {
                Row(Modifier.fillMaxWidth().statusBarsPadding().padding(horizontal = 8.dp, vertical = 6.dp).heightIn(min = 48.dp), verticalAlignment = Alignment.CenterVertically) {
                    if (back != null) IcoBtn("back", T("Orqaga"), bg = Color.Transparent, tint = LocalContentColor.current, on = back) else Spacer(Modifier.width(10.dp)); Txt(title, Modifier.weight(1f).padding(horizontal = 4.dp), 19.sp, FontWeight.SemiBold, max = 1); tools()
                }
                if (hero != null) Column(Modifier.fillMaxWidth().padding(start = 18.dp, end = 18.dp, top = 6.dp, bottom = 26.dp), horizontalAlignment = Alignment.CenterHorizontally, content = hero)
            }
        }
        Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).navigationBarsPadding().padding(horizontal = if (plain) 10.dp else 0.dp, vertical = 10.dp)) {
            if (plain) Column(verticalArrangement = Arrangement.spacedBy(10.dp), content = content) else Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp)).background(C.card).padding(18.dp), Arrangement.spacedBy(14.dp), content = content)
        }
    }

/** Pastdan chiqadigan oyna */
@OptIn(ExperimentalMaterial3Api::class)
@Composable fun Sheet(title: String, close: () -> Unit, content: @Composable ColumnScope.() -> Unit) =
    ModalBottomSheet(close, sheetState = rememberModalBottomSheetState(true), containerColor = C.card, contentColor = C.ink) {
        Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).imePadding().padding(start = 18.dp, end = 18.dp, bottom = 24.dp), Arrangement.spacedBy(12.dp)) { H(title, size = 21.sp); content() }
    }
@Composable fun Ask(title: String, yes: String, close: () -> Unit, danger: Boolean = false, on: () -> Unit) = AlertDialog(close, { Btn(yes, kind = if (danger) "d" else "p") { close(); on() } }, dismissButton = { Btn(T("Yo‘q"), kind = "s", on = close) }, title = { Txt(title, size = 18.sp, w = FontWeight.SemiBold) }, containerColor = C.card)

/** Bitta seriyali ustunli grafik: qiymati ustida, tanlangani rangli. Yonga suriladi */
@Composable fun Bars(rows: List<Pair<String, Long>>) {
    if (rows.isEmpty()) return Muted(T("Hali yo‘q")); var sel by remember(rows) { mutableIntStateOf(rows.lastIndex) }; val max = rows.maxOf { it.second }.coerceAtLeast(1); val st = rememberScrollState(); LaunchedEffect(rows) { st.scrollTo(st.maxValue) }
    Row(Modifier.fillMaxWidth().horizontalScroll(st), Arrangement.spacedBy(6.dp, Alignment.CenterHorizontally), Alignment.Bottom) { rows.forEachIndexed { i, r ->
        Column(Modifier.width(78.dp).clip(RoundedCornerShape(8.dp)).clickable { sel = i }.semantics(true) { contentDescription = "${r.first}: ${som(r.second)}" }, horizontalAlignment = Alignment.CenterHorizontally) {
            Txt(som(r.second).substringBeforeLast('\u00a0'), size = 12.sp, color = if (i == sel) C.ink else C.muted, max = 1); Spacer(Modifier.height(5.dp))
            Box(Modifier.fillMaxWidth().height((110f * r.second.coerceAtLeast(0) / max).dp.coerceAtLeast(4.dp)).background(if (i == sel) C.cyan else if (C.dark) Color(0xFF4A5062) else Color(0xFFCBCED4), RoundedCornerShape(topStart = 10.dp, topEnd = 10.dp, bottomStart = 4.dp, bottomEnd = 4.dp)))
            Txt(r.first, Modifier.padding(top = 6.dp), 12.sp, if (i == sel) FontWeight.SemiBold else FontWeight.Normal, if (i == sel) C.ink else C.muted) } } }
}

@Composable fun statusTag(s: String) = when (s) {
    "scheduled" -> Tag(T("Rejalashtirilgan")); "searching" -> Tag(T("Qidirilmoqda"), C.sand); "accepted" -> Tag(T("Yo‘lda"), C.blue, Color.White); "arrived" -> Tag(T("Yetib keldi"), C.blue, Color.White)
    "started" -> Tag(T("Safarda"), C.blue, Color.White); "done" -> Tag(T("Yakunlandi"), fg = C.green); "cancelled" -> Tag(T("Bekor qilingan"), C.redSoft, C.red); else -> Tag(T("Mashina topilmadi"), C.redSoft, C.red)
}
