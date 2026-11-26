import java.io.FileInputStream
import java.util.Properties

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

// ── Signature de l'APK Release ────────────────────────────────────────────────
// Fichier android/key.properties (NON versionné) :
//   storeFile=../keystore/dgtt-hub-tv.jks
//   storePassword=…   keyAlias=dgtt-hub-tv   keyPassword=…
val keystoreProperties = Properties()
val keystorePropertiesFile = rootProject.file("key.properties")
val signatureDisponible = keystorePropertiesFile.exists()
if (signatureDisponible) {
    keystoreProperties.load(FileInputStream(keystorePropertiesFile))
}

// ── Trafic non chiffré (HTTP / WS) ────────────────────────────────────────────
// Interdit par défaut (production en HTTPS / WSS).
// Pour un serveur du réseau local encore en HTTP :
//   flutter build apk --release -Pdgtt.allowCleartext=true
val autoriserHttp = (project.findProperty("dgtt.allowCleartext") as String?)?.toBoolean() ?: false

// ── V1.2 : autorité de certification interne (HTTPS sur le réseau local) ─────
// Si assets/certs/dgtt-ca.pem est présent, il est déclaré comme autorité de
// confiance SUPPLÉMENTAIRE dans network_security_config (lecture audio native).
// Les autorités du système restent reconnues ; aucune vérification n'est désactivée.
// Le même fichier est chargé côté Dart par CertificatsService (REST + WSS).
val autoriteInterne = file("../../assets/certs/dgtt-ca.pem")
val avecAutoriteInterne = autoriteInterne.exists() &&
    autoriteInterne.readText().contains("-----BEGIN CERTIFICATE-----")
val resGeneres = layout.buildDirectory.dir("generated/res/dgtt-securite").get().asFile
run {
    resGeneres.deleteRecursively()
    File(resGeneres, "xml").mkdirs()
    if (avecAutoriteInterne) {
        File(resGeneres, "raw").mkdirs()
        autoriteInterne.copyTo(File(resGeneres, "raw/dgtt_ca.pem"), overwrite = true)
    }
    val ancre = if (avecAutoriteInterne) "\n            <certificates src=\"@raw/dgtt_ca\" />" else ""
    File(resGeneres, "xml/network_security_config.xml").writeText(
        """
        |<?xml version="1.0" encoding="utf-8"?>
        |<!-- Généré par build.gradle.kts (V1.2) — ne pas modifier à la main -->
        |<network-security-config>
        |    <base-config cleartextTrafficPermitted="$autoriserHttp">
        |        <trust-anchors>
        |            <certificates src="system" />$ancre
        |        </trust-anchors>
        |    </base-config>
        |</network-security-config>
        |""".trimMargin()
    )
}

android {
    namespace = "cg.gouv.dgtt.dgtt_hub_tv"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    sourceSets["main"].res.srcDir(resGeneres)

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        applicationId = "cg.gouv.dgtt.dgtt_hub_tv"
        // Android TV 7.0+ (API 24) : couvre les téléviseurs Android / Google TV en service
        minSdk = maxOf(flutter.minSdkVersion, 24)
        targetSdk = flutter.targetSdkVersion
        versionCode = flutter.versionCode
        versionName = flutter.versionName
        manifestPlaceholders["usesCleartextTraffic"] = autoriserHttp.toString()
    }

    signingConfigs {
        if (signatureDisponible) {
            create("release") {
                keyAlias = keystoreProperties["keyAlias"] as String
                keyPassword = keystoreProperties["keyPassword"] as String
                storeFile = file(keystoreProperties["storeFile"] as String)
                storePassword = keystoreProperties["storePassword"] as String
            }
        }
    }

    buildTypes {
        release {
            // Signature officielle si key.properties est présent ; sinon clé de debug
            // (APK de test uniquement, jamais pour la production).
            signingConfig = if (signatureDisponible) signingConfigs.getByName("release")
                            else signingConfigs.getByName("debug")
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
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
