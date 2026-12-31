import java.util.Properties

plugins { id("com.android.application"); id("org.jetbrains.kotlin.android"); id("org.jetbrains.kotlin.plugin.compose") }

// Imzo kaliti repoda saqlanmaydi: key.properties (storeFile, storePassword, keyAlias, keyPassword)
val keys = Properties().apply { rootProject.file("key.properties").takeIf { it.exists() }?.inputStream()?.use { load(it) } }
val url = property("yogoUrl").toString().trimEnd('/')

// Mashina suratlari va tarjimalar sayt bilan bitta manbadan olinadi
val shared = tasks.register("sharedAssets") {
    val web = rootProject.file("../web/public/assets"); val out = layout.buildDirectory.dir("shared")
    inputs.dir(web.resolve("cars")); inputs.files(web.resolve("lang.js"), web.resolve("mapcolors.js")); outputs.dir(out)
    doLast {
        val d = out.get().asFile
        web.resolve("cars").copyRecursively(d.resolve("cars"), true)
        d.resolve("lang.txt").writeText(web.resolve("lang.js").readText().substringAfter("const D = `").substringBefore("`;").trim())
        d.resolve("map.txt").writeText(web.resolve("mapcolors.js").readText().substringAfter("const D = `").substringBefore("`;").trim())
    }
}

android {
    namespace = "uz.yogo.app"
    compileSdk = 36
    defaultConfig { minSdk = 26; targetSdk = 36; versionCode = 1; versionName = "1.0.0"; buildConfigField("String", "BASE_URL", "\"$url\"") }
    flavorDimensions += "kim"
    productFlavors {
        listOf("client", "driver", "courier").forEach { create(it) { dimension = "kim"; applicationId = "uz.yogo.$it"; buildConfigField("String", "ROLE", "\"$it\"") } }
    }
    if (keys.isNotEmpty()) signingConfigs { create("release") { storeFile = rootProject.file(keys.getProperty("storeFile")); storePassword = keys.getProperty("storePassword"); keyAlias = keys.getProperty("keyAlias"); keyPassword = keys.getProperty("keyPassword") } }
    buildTypes { release { isMinifyEnabled = true; isShrinkResources = true; proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt")); signingConfig = signingConfigs.findByName("release") } }
    buildFeatures { compose = true; buildConfig = true }
    compileOptions { sourceCompatibility = JavaVersion.VERSION_17; targetCompatibility = JavaVersion.VERSION_17 }
    sourceSets["main"].assets.srcDir(shared.map { it.outputs.files.singleFile })
    lint { disable += "NotificationPermission" } // LineService faqat haydovchi va kuryerda ishlaydi, ruxsat o'sha manifestlarda
    testOptions.unitTests { isIncludeAndroidResources = true; all { it.maxHeapSize = "2g"; it.systemProperty("robolectric.graphicsMode", "NATIVE") } }
}
kotlin { compilerOptions { jvmTarget.set(org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17) } }
tasks.named("preBuild") { dependsOn(shared) }
// Relizda shifrlanmagan aloqa bo'lmasin
gradle.taskGraph.whenReady { if (allTasks.any { it.project == project && it.name.matches(Regex("(assemble|bundle).*Release")) } && !url.startsWith("https://")) throw GradleException("Reliz uchun HTTPS manzil kerak: -PyogoUrl=https://DOMEN") }

dependencies {
    implementation(project(":core"))
    implementation(platform("androidx.compose:compose-bom:2025.09.00"))
    implementation("androidx.compose.material3:material3")
    implementation("androidx.activity:activity-compose:1.11.0")
    implementation("androidx.lifecycle:lifecycle-runtime-compose:2.9.4")
    implementation("org.osmdroid:osmdroid-android:6.1.20")
    testImplementation("junit:junit:4.13.2")
    testImplementation("org.robolectric:robolectric:4.16")
    testImplementation(platform("androidx.compose:compose-bom:2025.09.00"))
    testImplementation("androidx.compose.ui:ui-test-junit4")
    testImplementation("androidx.test:core:1.7.0")
    debugImplementation("androidx.compose.ui:ui-test-manifest")
}
