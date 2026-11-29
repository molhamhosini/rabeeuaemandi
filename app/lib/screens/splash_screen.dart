import 'dart:async';

import 'package:material_ui/material_ui.dart';
import 'package:video_player/video_player.dart';

import '../theme.dart';

/// First thing people see: a short video of our lambs and banquets with the logo on top.
/// [onDone] is called when the video ends, when the customer taps to skip, or after a
/// safety timeout if the video can't play.
class SplashScreen extends StatefulWidget {
  final VoidCallback? onDone;
  const SplashScreen({super.key, this.onDone});

  @override
  State<SplashScreen> createState() => _SplashScreenState();
}

class _SplashScreenState extends State<SplashScreen> {
  final _video = VideoPlayerController.asset('assets/images/splash.mp4', videoPlayerOptions: VideoPlayerOptions(mixWithOthers: true));
  Timer? _safety;
  bool _done = false;

  @override
  void initState() {
    super.initState();
    _safety = Timer(const Duration(seconds: 7), _finish);
    _video.initialize().then((_) {
      if (!mounted) return;
      setState(() {});
      _video
        ..setVolume(0)
        ..play();
    }).catchError((_) {
      // no video (old phone, codec): show the logo a little longer, then go on
      _safety?.cancel();
      _safety = Timer(const Duration(milliseconds: 1800), _finish);
    });
    _video.addListener(() {
      final v = _video.value;
      if (v.isInitialized && v.duration > Duration.zero && v.position >= v.duration) _finish();
    });
  }

  void _finish() {
    if (_done || !mounted) return;
    _done = true;
    widget.onDone?.call();
  }

  @override
  void dispose() {
    _safety?.cancel();
    _video.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final ready = _video.value.isInitialized;
    return Scaffold(
      backgroundColor: Brand.night,
      body: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: _finish,
        child: Stack(fit: StackFit.expand, children: [
          if (ready)
            FittedBox(
              fit: BoxFit.cover,
              child: SizedBox(width: _video.value.size.width, height: _video.value.size.height, child: VideoPlayer(_video)),
            ),
          // darken the video so the logo reads well
          const DecoratedBox(
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                colors: [Color(0x992A1C11), Color(0x332A1C11), Color(0xE62A1C11)],
                stops: [0, .45, 1],
              ),
            ),
          ),
          SafeArea(
            child: Column(children: [
              const Spacer(flex: 5),
              TweenAnimationBuilder<double>(
                tween: Tween(begin: 0, end: 1),
                duration: const Duration(milliseconds: 1100),
                curve: Curves.easeOutCubic,
                builder: (_, t, child) => Opacity(opacity: t, child: Transform.scale(scale: .85 + .15 * t, child: child)),
                child: Container(
                  padding: const EdgeInsets.all(6),
                  decoration: const BoxDecoration(color: Color(0xF2FBF4E6), shape: BoxShape.circle),
                  child: Image.asset('assets/images/logo.png', width: 170),
                ),
              ),
              const Spacer(),
              if (!ready) const SizedBox(width: 26, height: 26, child: CircularProgressIndicator(strokeWidth: 2.5, color: Brand.goldLight)),
              const SizedBox(height: 40),
            ]),
          ),
        ]),
      ),
    );
  }
}
