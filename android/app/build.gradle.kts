plugins {
    id("com.android.application")
}

// One increment per release. The last digit is the minor version.
val releaseCode = 11
fun mobileVersion(code: Int): String = "${code / 10}.${code % 10}"

android {
    namespace = "dev.prus.jobboard"
    compileSdk = 36

    defaultConfig {
        applicationId = "dev.prus.jobboard"
        minSdk = 28
        targetSdk = 36
        versionCode = releaseCode
        versionName = mobileVersion(releaseCode)
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    buildTypes {
        debug {
            applicationIdSuffix = ".debug"
            versionNameSuffix = "-debug"
        }
        release {
            isMinifyEnabled = false
            // Release signing is supplied through an owner-managed local configuration.
            // Never distribute an unsigned or debug build.
        }
    }
}

tasks.register("verifyMobileVersion") {
    doLast {
        check(releaseCode >= 10)
        check(mobileVersion(19) == "1.9")
        check(mobileVersion(20) == "2.0")
        check(mobileVersion(21) == "2.1")
    }
}
