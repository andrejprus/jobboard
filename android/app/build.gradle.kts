import groovy.json.JsonSlurper

plugins {
    id("com.android.application")
}

// One increment per release. The last digit is the minor version.
val releaseCode = providers.gradleProperty("jobboardReleaseCode").orNull?.toInt()
    ?: (JsonSlurper().parse(rootProject.file("../resources/android/release.json")) as Map<*, *>)["code"].toString().toInt()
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

dependencies {
    implementation("androidx.activity:activity:1.13.0")
}

// Keep launcher labels in sync with the portal's translation catalogue.
abstract class GenerateShortcutResources : DefaultTask() {
    @get:Input abstract val appId: Property<String>
    @get:InputFile @get:PathSensitive(PathSensitivity.NONE)
    abstract val languages: RegularFileProperty
    @get:InputDirectory @get:PathSensitive(PathSensitivity.RELATIVE)
    abstract val catalog: DirectoryProperty
    @get:OutputDirectory abstract val output: DirectoryProperty

    @TaskAction
    fun generate() {
        val config = JsonSlurper().parse(languages.get().asFile) as Map<*, *>
        val res = output.get().asFile
        res.deleteRecursively()
        val defaultLanguage = config["default"]
        val shortcuts = mapOf("jobs_in_europe" to "jobs.europe.title", "job_locations" to "jobs.discovery.locations")
        for (locale in (config["locales"] as Map<*, *>).keys) {
            val labels = JsonSlurper().parse(catalog.file("${locale}.json").get().asFile) as Map<*, *>
            val strings = shortcuts.entries.joinToString("") { (name, key) ->
                val title = labels[key] as? String
                require(!title.isNullOrBlank()) { "Missing $key for $locale" }
                val escaped = title.replace("&", "&amp;").replace("<", "&lt;").replace("\"", "\\\"")
                """<string name="$name">"$escaped"</string>"""
            }
            val values = res.resolve(if (locale == defaultLanguage) "values" else "values-$locale")
            values.mkdirs()
            val target = if (locale == defaultLanguage)
                """<string name="shortcut_target_package" translatable="false">${appId.get()}</string>""" else ""
            values.resolve("shortcuts.xml").writeText("<resources>$target$strings</resources>")
        }
    }
}

androidComponents.onVariants { variant ->
    val task = tasks.register<GenerateShortcutResources>("generate${variant.name.replaceFirstChar { it.uppercase() }}Shortcuts") {
        appId.set(variant.applicationId)
        languages.set(rootProject.layout.projectDirectory.file("../database/data/system/locales.json"))
        catalog.set(rootProject.layout.projectDirectory.dir("../resources/js/localization/locales"))
    }
    variant.sources.res?.addGeneratedSourceDirectory(task, GenerateShortcutResources::output)
}

tasks.register("verifyMobileVersion") {
    doLast {
        check(releaseCode >= 10)
        check(mobileVersion(19) == "1.9")
        check(mobileVersion(20) == "2.0")
        check(mobileVersion(21) == "2.1")
    }
}
