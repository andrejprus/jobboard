plugins {
    id("com.android.application")
}

android {
    namespace = "dev.prus.jobboard"
    compileSdk = 36

    defaultConfig {
        applicationId = "dev.prus.jobboard"
        minSdk = 28
        targetSdk = 36
        versionCode = 1
        versionName = "1.0.0"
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
