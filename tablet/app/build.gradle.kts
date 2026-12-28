plugins { id("com.android.application") }

// The site the app opens. Tests point it at a local copy: -PbaseUrl=http://10.0.2.2:8000
val baseUrl = (findProperty("baseUrl") as String?) ?: "https://rabeeuaemandi.com"

android {
    namespace = "com.rabeeuaemandi.tablet"
    compileSdk = 36
    defaultConfig {
        applicationId = "com.rabeeuaemandi.tablet"
        minSdk = 24
        targetSdk = 35
        versionCode = 1
        versionName = "1.0.0"
        buildConfigField("String", "BASE_URL", "\"$baseUrl\"")
    }
    buildFeatures { buildConfig = true }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
}
