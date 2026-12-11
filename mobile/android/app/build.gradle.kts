import java.util.Properties

// Release potpis: android/key.properties (NIJE u repou; vidi key.properties.example).
// Bez njega release build pada na debug kljuc SAMO za lokalno testiranje (nije za Play).
val keystoreProperties = Properties().apply {
    val file = rootProject.file("key.properties")
    if (file.exists()) file.inputStream().use { load(it) }
}

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

android {
    namespace = "app.termini.business"
    // Play: od 2026-08-31 novi update-i moraju ciljati Android 16 (API 36). Eksplicitno, ne preko
    // flutter.targetSdkVersion, da starija Flutter verzija ne spusti cilj ispod zahtjeva.
    compileSdk = 36
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        // applicationId se NE MOZE mijenjati poslije prvog uploada u Play.
        applicationId = "app.termini.business"
        minSdk = 24
        targetSdk = 36
        versionCode = flutter.versionCode
        versionName = flutter.versionName
    }

    // 16 KB page size (Play, obavezno za update-e od 2027-02-01): nekomprimirane .so biblioteke
    // (AGP 8.5.1+ ih poravnava na 16 KB pri pakovanju); legacy pakovanje bi ih komprimovalo i
    // pokvarilo poravnanje.
    packaging {
        jniLibs {
            useLegacyPackaging = false
        }
    }

    signingConfigs {
        create("release") {
            if (keystoreProperties.isNotEmpty()) {
                storeFile = file(keystoreProperties.getProperty("storeFile"))
                storePassword = keystoreProperties.getProperty("storePassword")
                keyAlias = keystoreProperties.getProperty("keyAlias")
                keyPassword = keystoreProperties.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        release {
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
            signingConfig = if (keystoreProperties.isNotEmpty()) signingConfigs.getByName("release") else signingConfigs.getByName("debug")
        }
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}
