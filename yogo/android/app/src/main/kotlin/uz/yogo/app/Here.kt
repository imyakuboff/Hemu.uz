package uz.yogo.app

import android.Manifest
import android.content.Context
import android.content.pm.PackageManager
import android.location.LocationManager
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.core.location.LocationManagerCompat

private fun allowed() = listOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION).any { App.ctx.checkSelfPermission(it) == PackageManager.PERMISSION_GRANTED }

@Suppress("MissingPermission") // allowed() tekshirilgan
private fun locate(quiet: Boolean = false, ok: (Double, Double) -> Unit) {
    val lm = App.ctx.getSystemService(Context.LOCATION_SERVICE) as LocationManager; val fine = App.ctx.checkSelfPermission(Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED
    val p = listOf(LocationManager.NETWORK_PROVIDER, LocationManager.GPS_PROVIDER).filter { (it != LocationManager.GPS_PROVIDER || fine) && lm.allProviders.contains(it) && lm.isProviderEnabled(it) }
    if (p.isEmpty()) { if (!quiet) App.toast = T("Telefonda joylashuvni yoqing"); return }
    var sent = false; p.forEach { k -> LocationManagerCompat.getCurrentLocation(lm, k, null as android.os.CancellationSignal?, androidx.core.content.ContextCompat.getMainExecutor(App.ctx)) { l -> if (l != null && !sent) { sent = true; ok(l.latitude, l.longitude) } } }
}

/** Joriy joyni so'raydi; ruxsat yo'q bo'lsa avval ruxsat oynasini ochadi */
@Composable fun rememberHere(): ((Double, Double) -> Unit) -> Unit {
    var wait by remember { mutableStateOf<((Double, Double) -> Unit)?>(null) }
    val ask = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { r -> if (r.values.any { it }) wait?.let { locate(ok = it) } else App.toast = T("Joylashuvga ruxsat bering"); wait = null }
    return { ok -> if (allowed()) locate(ok = ok) else { wait = ok; ask.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION)) } }
}
/** Ruxsat allaqachon berilgan bo'lsa, so'ramasdan joyni oladi */
fun hereIfAllowed(ok: (Double, Double) -> Unit) { if (allowed()) locate(true, ok) }
