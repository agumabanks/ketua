package com.sanyu.ketua

import android.annotation.TargetApi
import android.view.WindowManager
import java.util.function.Consumer
import android.app.Activity
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Matrix
import android.media.ExifInterface
import android.media.AudioManager
import android.media.AudioAttributes
import android.os.Build
import android.provider.MediaStore
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel
import java.io.File

class MainActivity : FlutterActivity() {
    private var privacyChannel: MethodChannel? = null
    private var privacySecure = false
    private var privacyWatching = false
    private var privacyStarted = false
    private var recordingVisible = false
    private var screenshotWatcher: PrivacyWatcher? = null
    private var recordingWatcher: PrivacyWatcher? = null
    private var photoIsVideo = false
    private var photoResult: MethodChannel.Result? = null
    private val photoRequest = 4812

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        // Also reject privileged playback capture, before any player is created.
        if (Build.VERSION.SDK_INT >= 29) {
            (getSystemService(AUDIO_SERVICE) as AudioManager)
                .setAllowedCapturePolicy(AudioAttributes.ALLOW_CAPTURE_BY_NONE)
        }
        privacyChannel = MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "ketua/privacy")
        privacyChannel?.setMethodCallHandler { call, result ->
            when(call.method) {
                "secure" -> {
                    privacySecure = call.argument<Boolean>("enabled") == true
                    if(privacySecure) window.addFlags(WindowManager.LayoutParams.FLAG_SECURE)
                    else window.clearFlags(WindowManager.LayoutParams.FLAG_SECURE)
                    if(Build.VERSION.SDK_INT >= 33) setRecentsScreenshotEnabled(!privacySecure)
                    result.success(privacyStatus())
                }
                "watch" -> {
                    privacyWatching = call.argument<Boolean>("enabled") == true
                    updatePrivacyWatchers(); result.success(privacyStatus())
                }
                "status" -> result.success(privacyStatus())
                else -> result.notImplemented()
            }
        }
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "ketua/photos")
            .setMethodCallHandler { call, result ->
                if (call.method != "pick") { result.notImplemented(); return@setMethodCallHandler }
                if (photoResult != null) { result.error("busy", "A photo is already being selected.", null); return@setMethodCallHandler }
                photoIsVideo = call.argument<Boolean>("video") == true
                val mediaType = if(photoIsVideo) "video/*" else "image/*"
                // Photo-only gallery on older phones avoids the unreliable DocumentsUI flow.
                val intent = if (Build.VERSION.SDK_INT >= 33)
                    Intent(MediaStore.ACTION_PICK_IMAGES).setType(mediaType)
                else Intent(Intent.ACTION_PICK, if(photoIsVideo) MediaStore.Video.Media.EXTERNAL_CONTENT_URI else MediaStore.Images.Media.EXTERNAL_CONTENT_URI).setType(mediaType)
                photoResult = result
                try { startActivityForResult(intent, photoRequest) }
                catch (_: Exception) { photoResult = null; result.error("unavailable", "No photo gallery is available.", null) }
            }
    }

    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        super.onActivityResult(requestCode, resultCode, data)
        if (requestCode != photoRequest) return
        val callback = photoResult ?: return
        val uri = data?.data
        if (resultCode != Activity.RESULT_OK || uri == null) {
            photoResult = null; callback.success(null); return
        }
        val selectedVideo = photoIsVideo
        Thread {
            val source = File.createTempFile("ketua-photo-source-", ".tmp", cacheDir)
            var output: File? = null
            try {
                contentResolver.openInputStream(uri)?.use { input ->
                    source.outputStream().use { sink ->
                        val bytes = ByteArray(8192); var total = 0L
                        while (true) {
                            val read = input.read(bytes); if (read < 0) break
                            total += read
                            check(total <= (if(selectedVideo) 60L else 25L) * 1024 * 1024) { "Photo is too large." }
                            sink.write(bytes, 0, read)
                        }
                    }
                } ?: error("Photo cannot be opened.")
                if(selectedVideo) {
                    val ext = when(contentResolver.getType(uri)) { "video/quicktime" -> ".mov"; "video/webm" -> ".webm"; else -> ".mp4" }
                    output = File.createTempFile("ketua-chat-video-", ext, cacheDir)
                    source.copyTo(output, overwrite = true)
                    val videoPath = output.path
                    runOnUiThread { photoResult = null; callback.success(videoPath) }
                    return@Thread
                }
                val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
                BitmapFactory.decodeFile(source.path, bounds)
                check(bounds.outWidth > 0 && bounds.outHeight > 0) { "Unsupported photo." }
                var sample = 1
                while (maxOf(bounds.outWidth, bounds.outHeight) / sample > 3200) sample *= 2
                val bitmap = BitmapFactory.decodeFile(source.path, BitmapFactory.Options().apply { inSampleSize = sample }) ?: error("Unsupported photo.")
                val matrix = Matrix()
                val orientation = try { ExifInterface(source.path).getAttributeInt(ExifInterface.TAG_ORIENTATION, ExifInterface.ORIENTATION_NORMAL) } catch (_: Exception) { 1 }
                when (orientation) {
                    2 -> matrix.setScale(-1f, 1f)
                    3 -> matrix.setRotate(180f)
                    4 -> matrix.setScale(1f, -1f)
                    5 -> { matrix.setRotate(90f); matrix.postScale(-1f, 1f) }
                    6 -> matrix.setRotate(90f)
                    7 -> { matrix.setRotate(-90f); matrix.postScale(-1f, 1f) }
                    8 -> matrix.setRotate(-90f)
                }
                val scale = minOf(1f, 1600f / maxOf(bitmap.width, bitmap.height))
                matrix.postScale(scale, scale)
                val normalized = Bitmap.createBitmap(bitmap, 0, 0, bitmap.width, bitmap.height, matrix, true)
                output = File.createTempFile("ketua-chat-photo-", ".jpg", cacheDir)
                output.outputStream().use { check(normalized.compress(Bitmap.CompressFormat.JPEG, 85, it)) }
                if (normalized !== bitmap) normalized.recycle()
                bitmap.recycle()
                val path = output.path
                runOnUiThread { photoResult = null; callback.success(path) }
            } catch (_: Exception) {
                output?.delete()
                runOnUiThread { photoResult = null; callback.error("photo_failed", "Could not open this photo. Try another image.", null) }
            } finally { source.delete() }
        }.start()
    }
    private fun privacyStatus(): Map<String, Any> = mapOf(
        "can_block_capture" to true,
        "can_detect_screenshots" to (Build.VERSION.SDK_INT >= 34),
        "can_detect_recording" to (Build.VERSION.SDK_INT >= 35),
        "recording" to recordingVisible,
        "secured" to privacySecure
    )
    override fun onStart() { super.onStart(); privacyStarted=true; updatePrivacyWatchers() }
    override fun onStop() { privacyStarted=false; updatePrivacyWatchers(); super.onStop() }
    private fun updatePrivacyWatchers() {
        screenshotWatcher?.stop(); screenshotWatcher=null
        recordingWatcher?.stop(); recordingWatcher=null
        if(!privacyStarted || !privacyWatching) return
        if(Build.VERSION.SDK_INT >= 34) screenshotWatcher = ScreenshotWatcher(this) {
            if(!privacySecure) privacyChannel?.invokeMethod("capture", mapOf("kind" to "screenshot"))
        }
        if(Build.VERSION.SDK_INT >= 35) recordingWatcher = RecordingWatcher(this) { visible ->
            val changed = recordingVisible != visible
            recordingVisible=visible
            privacyChannel?.invokeMethod("recordingState", mapOf("recording" to visible))
            if(visible && changed && !privacySecure) privacyChannel?.invokeMethod("capture", mapOf("kind" to "recording"))
        }
    }
    private interface PrivacyWatcher { fun stop() }
    @TargetApi(34)
    private class ScreenshotWatcher(private val activity: Activity, onCapture: () -> Unit): PrivacyWatcher {
        private val callback = Activity.ScreenCaptureCallback { onCapture() }
        init { activity.registerScreenCaptureCallback(activity.mainExecutor, callback) }
        override fun stop() { activity.unregisterScreenCaptureCallback(callback) }
    }
    @TargetApi(35)
    private class RecordingWatcher(private val activity: Activity, onChange: (Boolean) -> Unit): PrivacyWatcher {
        private val callback = Consumer<Int> { onChange(it == WindowManager.SCREEN_RECORDING_STATE_VISIBLE) }
        init {
            val state = activity.windowManager.addScreenRecordingCallback(activity.mainExecutor, callback)
            onChange(state == WindowManager.SCREEN_RECORDING_STATE_VISIBLE)
        }
        override fun stop() { activity.windowManager.removeScreenRecordingCallback(callback) }
    }

}
