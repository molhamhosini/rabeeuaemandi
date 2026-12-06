import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

/// A cartoon cook drawn in code for the splash: white hat and coat, a big moustache, one hand waving
/// a ladle and the other presenting the mansaf. Drawn in a 200 x 240 box, scaled to the canvas.
/// [wave] is the ladle arm's swing (-1..1), [blink] closes the eyes (0 open, 1 shut).
class ChefPainter extends CustomPainter {
  final double wave;
  final double blink;
  ChefPainter({this.wave = 0, this.blink = 0});

  static const _skin = Color(0xFFE9B98C);
  static const _skinDark = Color(0xFFCF9A6C);
  static const _white = Color(0xFFFFFCF5);
  static const _shade = Color(0xFFE7DCCB);
  static const _hair = Color(0xFF3B2614);
  static const _gold = Color(0xFFD9B27C);
  static const _red = Color(0xFFA8382A);
  static const _steel = Color(0xFFC9CED3);

  @override
  void paint(Canvas canvas, Size size) {
    final s = math.min(size.width / 200, size.height / 240);
    canvas.save();
    canvas.translate((size.width - 200 * s) / 2, size.height - 240 * s);
    canvas.scale(s);

    final fill = Paint()..style = PaintingStyle.fill;
    final outline = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 2.2
      ..strokeJoin = StrokeJoin.round
      ..strokeCap = StrokeCap.round
      ..color = _hair;

    // presenting arm (viewer's right), drawn behind the coat
    _arm(canvas, const Offset(138, 156), const Offset(176, 196), outline, openHand: true);

    // coat
    final coat = RRect.fromRectAndCorners(const Rect.fromLTRB(56, 140, 144, 250),
        topLeft: const Radius.circular(34), topRight: const Radius.circular(34));
    canvas.drawRRect(coat, fill..color = _white);
    canvas.drawRRect(coat, outline);
    // double-breasted front and gold buttons
    canvas.drawLine(const Offset(100, 150), const Offset(100, 250), outline..strokeWidth = 1.4);
    outline.strokeWidth = 2.2;
    for (final b in const [Offset(88, 172), Offset(88, 194), Offset(88, 216), Offset(112, 172), Offset(112, 194), Offset(112, 216)]) {
      canvas.drawCircle(b, 3.6, fill..color = _gold);
    }
    // shading on the coat side
    canvas.drawPath(
        Path()
          ..moveTo(130, 150)
          ..quadraticBezierTo(144, 170, 144, 250)
          ..lineTo(134, 250)
          ..quadraticBezierTo(136, 175, 126, 152)
          ..close(),
        fill..color = _shade);

    // neck scarf
    canvas.drawPath(
        Path()
          ..moveTo(84, 138)
          ..lineTo(116, 138)
          ..lineTo(100, 160)
          ..close(),
        fill..color = _red);
    canvas.drawCircle(const Offset(100, 141), 6, fill..color = _red);

    // head
    canvas.drawCircle(const Offset(68, 108), 7.5, fill..color = _skin);
    canvas.drawCircle(const Offset(132, 108), 7.5, fill..color = _skin);
    canvas.drawCircle(const Offset(100, 106), 31, fill..color = _skin);
    canvas.drawCircle(const Offset(100, 106), 31, outline);
    // cheeks
    canvas.drawCircle(const Offset(80, 116), 6.5, fill..color = const Color(0x55E0705A));
    canvas.drawCircle(const Offset(120, 116), 6.5, fill..color = const Color(0x55E0705A));
    // eyebrows
    canvas.drawArc(const Rect.fromLTWH(81, 89, 14, 8), math.pi * 1.1, math.pi * .8, false, outline..strokeWidth = 2.6);
    canvas.drawArc(const Rect.fromLTWH(105, 89, 14, 8), math.pi * 1.1, math.pi * .8, false, outline);
    outline.strokeWidth = 2.2;
    // eyes (blinking)
    final eyeH = 8 * (1 - blink.clamp(0.0, 1.0)) + 1;
    for (final x in const [88.0, 112.0]) {
      canvas.drawOval(Rect.fromCenter(center: Offset(x, 103), width: 6.5, height: eyeH), fill..color = _hair);
      if (blink < .5) canvas.drawCircle(Offset(x + 1.2, 101), 1.2, fill..color = Colors.white);
    }
    // nose
    canvas.drawOval(Rect.fromCenter(center: const Offset(100, 113), width: 9, height: 7), fill..color = _skinDark);
    // smile
    canvas.drawArc(const Rect.fromLTWH(91, 116, 18, 14), math.pi * .15, math.pi * .7, false, outline);
    // big moustache
    final m = Path()
      ..moveTo(100, 117)
      ..cubicTo(92, 112, 80, 113, 74, 121)
      ..cubicTo(80, 119, 86, 124, 92, 123)
      ..cubicTo(96, 122, 99, 120, 100, 119)
      ..cubicTo(101, 120, 104, 122, 108, 123)
      ..cubicTo(114, 124, 120, 119, 126, 121)
      ..cubicTo(120, 113, 108, 112, 100, 117)
      ..close();
    canvas.drawPath(m, fill..color = _hair);

    // chef hat: band and three puffs
    final puff = Path()
      ..addOval(Rect.fromCircle(center: const Offset(77, 56), radius: 19))
      ..addOval(Rect.fromCircle(center: const Offset(100, 44), radius: 24))
      ..addOval(Rect.fromCircle(center: const Offset(123, 56), radius: 19))
      ..addRect(const Rect.fromLTRB(72, 58, 128, 80));
    canvas.drawPath(puff, fill..color = _white);
    canvas.drawPath(puff, outline);
    final band = RRect.fromRectAndRadius(const Rect.fromLTRB(70, 70, 130, 84), const Radius.circular(4));
    canvas.drawRRect(band, fill..color = _white);
    canvas.drawRRect(band, outline);
    canvas.drawLine(const Offset(86, 60), const Offset(86, 70), outline..strokeWidth = 1.4);
    canvas.drawLine(const Offset(114, 60), const Offset(114, 70), outline);
    outline.strokeWidth = 2.2;

    // waving arm with the ladle (viewer's left), swinging around the shoulder
    const shoulder = Offset(62, 156);
    final angle = -2.2 + wave * .32; // up and to the left
    final hand = shoulder + Offset(math.cos(angle), math.sin(angle)) * 50;
    _arm(canvas, shoulder, hand, outline);
    // ladle: handle up from the hand, bowl at the top
    final la = angle + .55;
    final tip = hand + Offset(math.cos(la), math.sin(la)) * 42;
    canvas.drawLine(hand, tip, Paint()
      ..color = _steel
      ..strokeWidth = 5
      ..strokeCap = StrokeCap.round);
    canvas.drawLine(hand, tip, outline..strokeWidth = 1.2);
    outline.strokeWidth = 2.2;
    canvas.drawCircle(tip, 9, fill..color = _steel);
    canvas.drawCircle(tip, 9, outline);
    canvas.drawCircle(hand, 9, fill..color = _skin);
    canvas.drawCircle(hand, 9, outline);

    canvas.restore();
  }

  /// A white sleeve from [from] to [to] with a cuff and a hand.
  void _arm(Canvas canvas, Offset from, Offset to, Paint outline, {bool openHand = false}) {
    canvas.drawLine(from, to, Paint()
      ..color = _hair
      ..strokeWidth = 21
      ..strokeCap = StrokeCap.round);
    canvas.drawLine(from, to, Paint()
      ..color = _white
      ..strokeWidth = 17
      ..strokeCap = StrokeCap.round);
    if (openHand) {
      final f = Paint()..color = _skin;
      canvas.drawOval(Rect.fromCenter(center: to + const Offset(6, 3), width: 22, height: 14), f);
      canvas.drawOval(Rect.fromCenter(center: to + const Offset(6, 3), width: 22, height: 14), outline);
      canvas.drawCircle(to + const Offset(-2, -5), 4.5, f);
      canvas.drawCircle(to + const Offset(-2, -5), 4.5, outline);
    }
  }

  @override
  bool shouldRepaint(ChefPainter old) => old.wave != wave || old.blink != blink;
}

/// Wavy steam lines rising from the dish; [t] runs 0..1 over and over.
class SteamPainter extends CustomPainter {
  final double t;
  final double opacity;
  SteamPainter(this.t, this.opacity);

  @override
  void paint(Canvas canvas, Size size) {
    if (opacity <= 0) return;
    for (var i = 0; i < 3; i++) {
      final phase = (t + i / 3) % 1;
      final x = size.width * (.3 + .2 * i);
      final y0 = size.height * (1 - phase * .6);
      final a = (math.sin(phase * math.pi) * opacity).clamp(0.0, 1.0);
      final p = Path()..moveTo(x, y0);
      for (var k = 1; k <= 8; k++) {
        final y = y0 - k * size.height * .05;
        p.lineTo(x + math.sin(k * .9 + phase * 6) * 6, y);
      }
      canvas.drawPath(
          p,
          Paint()
            ..style = PaintingStyle.stroke
            ..strokeWidth = 3
            ..strokeCap = StrokeCap.round
            ..color = Color.fromRGBO(255, 248, 235, .55 * a));
    }
  }

  @override
  bool shouldRepaint(SteamPainter old) => old.t != t || old.opacity != opacity;
}
