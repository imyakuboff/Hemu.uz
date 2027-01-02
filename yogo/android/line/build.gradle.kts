plugins { id("com.android.application") }
// Yogo Liniya: dispetcher telefonidagi qo'ng'iroqni panelga bildiradi
val url = property("yogoUrl").toString().trimEnd('/')
android {
    namespace = "uz.yogo.line"
    compileSdk = 36
    defaultConfig { applicationId = "uz.yogo.line"; minSdk = 26; targetSdk = 36; versionCode = 1; versionName = "1.5.0"; buildConfigField("String", "BASE_URL", "\"$url\"") }
    buildTypes { release { isMinifyEnabled = true; isShrinkResources = true; proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt")) } }
    buildFeatures { buildConfig = true }
    compileOptions { sourceCompatibility = JavaVersion.VERSION_17; targetCompatibility = JavaVersion.VERSION_17 }
    sourceSets["main"].res.srcDir("../app/src/main/res")
    testOptions.unitTests { isIncludeAndroidResources = true; all { it.systemProperty("robolectric.graphicsMode", "NATIVE") } }
}
gradle.taskGraph.whenReady { if (allTasks.any { it.project == project && it.name.matches(Regex("(assemble|bundle).*Release")) } && !url.startsWith("https://")) throw GradleException("Reliz uchun HTTPS manzil kerak: -PyogoUrl=https://DOMEN") }
dependencies {
    implementation(project(":core"))
    testImplementation("junit:junit:4.13.2")
    testImplementation("org.robolectric:robolectric:4.16")
    testImplementation("androidx.test:core:1.7.0")
}
