import groovy.json.JsonSlurper

plugins {
    id("com.android.application")
}

// One increment per release. The last digit is the minor version.
val releaseCode = 13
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
        for (locale in (config["locales"] as Map<*, *>).keys) {
            val labels = JsonSlurper().parse(catalog.file("${locale}.json").get().asFile) as Map<*, *>
            val title = labels["jobs.europe.title"] as? String
            require(!title.isNullOrBlank()) { "Missing jobs.europe.title for $locale" }
            val values = res.resolve(if (locale == defaultLanguage) "values" else "values-$locale")
            values.mkdirs()
            val label = title.replace("&", "&amp;").replace("<", "&lt;").replace("\"", "\\\"")
            val target = if (locale == defaultLanguage)
                """<string name="shortcut_target_package" translatable="false">${appId.get()}</string>""" else ""
            values.resolve("shortcuts.xml").writeText(
                """<resources>$target<string name="jobs_in_europe">"$label"</string></resources>"""
            )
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
