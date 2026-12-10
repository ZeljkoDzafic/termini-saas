# R8/ProGuard dopune za release (isMinifyEnabled=true). Flutter plugin dodaje svoja pravila.
# Nakon svakog dodavanja plugina testirati release build (prijava + secure storage).
-dontwarn com.google.android.play.core.**
-dontwarn com.google.errorprone.annotations.**
-dontwarn javax.annotation.**
-keep class com.google.crypto.tink.** { *; }
