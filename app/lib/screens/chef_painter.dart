import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

/// A cartoon cook drawn in code for the splash: tall pleated chef's hat, warm smiling face with a curled
/// moustache and a neat beard, white double-breasted coat with a red neckerchief, one hand waving a
/// ladle and the other presenting the mansaf. Drawn in a 200 x 240 box, scaled to the canvas.
/// [wave] is the ladle arm's swing (-1..1), [blink] closes the eyes (0 open, 1 shut).
class ChefPainter extends CustomPainter {
  final double wave;
  final double blink;
  ChefPainter({this.wave = 0, this.blink = 0});

  static const _ink = Color(0xFF4A2C17);
  static const _skin = Color(0xFFF1C49B);
  static const _skinLight = Color(0xFFFAD9B8);
  static const _skinDark = Color(0xFFD9A074);
  static const _hair = Color(0xFF2E1D10);
  static const _hairLight = Color(0xFF5A3A22);
  static const _white = Color(0xFFFFFDF8);
  static const _cream = Color(0xFFEDE3D2);
  static const _gold = Color(0xFFD4A253);
  static const _red = Color(0xFFB3362A);
  static const _redDark = Color(0xFF7E2218);
  static const _steel = Color(0xFFDCE1E6);
  static const _steelDark = Color(0xFF8E979F);

  Paint get _line => Paint()
    ..style = PaintingStyle.stroke
    ..strokeWidth = 2
    ..strokeJoin = StrokeJoin.round
    ..strokeCap = StrokeCap.round
    ..color = _ink;

  Paint _fill(Color c) => Paint()..color = c;

  Paint _grad(Rect r, List<Color> colors, {Alignment from = Alignment.topLeft, Alignment to = Alignment.bottomRight}) =>
      Paint()..shader = LinearGradient(begin: from, end: to, colors: colors).createShader(r);

  Paint _radial(Rect r, List<Color> colors, {Alignment center = const Alignment(-.35, -.4), double radius = .9}) =>
      Paint()..shader = RadialGradient(center: center, radius: radius, colors: colors).createShader(r);

  void _shape(Canvas c, Path p, Paint fill, {double stroke = 2}) {
    c.drawPath(p, fill);
    c.drawPath(p, _line..strokeWidth = stroke);
  }

  @override
  void paint(Canvas canvas, Size size) {
    final s = math.min(size.width / 200, size.height / 240);
    canvas.save();
    canvas.translate((size.width - 200 * s) / 2, size.height - 240 * s);
    canvas.scale(s);

    // soft shadow behind the figure so it stands off the dark background
    canvas.drawOval(const Rect.fromLTRB(40, 60, 160, 250),
        Paint()
          ..color = const Color(0x33000000)
          ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 14));

    // presenting arm (viewer's right), behind the coat
    _sleeve(canvas, const Offset(136, 160), const Offset(178, 194));
    _openHand(canvas, const Offset(182, 196));

    _coat(canvas);
    _neck(canvas);
    _head(canvas);
    _hat(canvas);

    // waving arm with the ladle (viewer's left), swinging around the shoulder
    const shoulder = Offset(64, 160);
    final angle = -2.15 + wave * .3;
    final hand = shoulder + Offset(math.cos(angle), math.sin(angle)) * 52;
    _sleeve(canvas, shoulder, hand);
    _ladle(canvas, hand, angle + .5);
    _fist(canvas, hand);

    canvas.restore();
  }

  void _coat(Canvas c) {
    final body = Path()
      ..moveTo(54, 250)
      ..lineTo(56, 176)
      ..quadraticBezierTo(58, 148, 86, 142)
      ..lineTo(114, 142)
      ..quadraticBezierTo(142, 148, 144, 176)
      ..lineTo(146, 250)
      ..close();
    const r = Rect.fromLTRB(54, 140, 146, 250);
    _shape(c, body, _grad(r, const [_white, _white, _cream], from: Alignment.topLeft, to: Alignment.bottomRight));
    // side shading
    c.drawPath(
        Path()
          ..moveTo(132, 150)
          ..quadraticBezierTo(146, 168, 146, 250)
          ..lineTo(136, 250)
          ..quadraticBezierTo(138, 180, 126, 150)
          ..close(),
        _fill(const Color(0x40B9A788)));
    // double-breasted front panel
    final panel = Path()
      ..moveTo(100, 150)
      ..quadraticBezierTo(124, 168, 122, 250);
    c.drawPath(panel, _line..strokeWidth = 1.5);
    // gold buttons with a highlight
    for (final b in const [Offset(90, 180), Offset(90, 204), Offset(90, 228), Offset(112, 180), Offset(112, 204), Offset(112, 228)]) {
      c.drawCircle(b, 4, _radial(Rect.fromCircle(center: b, radius: 4), const [Color(0xFFF6D99A), _gold, Color(0xFF9C7233)]));
      c.drawCircle(b, 4, _line..strokeWidth = 1);
    }
    // collar flaps
    for (final flip in const [-1.0, 1.0]) {
      final p = Path()
        ..moveTo(100, 146)
        ..lineTo(100 + 18 * flip, 141)
        ..quadraticBezierTo(100 + 24 * flip, 150, 100 + 20 * flip, 162)
        ..close();
      _shape(c, p, _fill(_white), stroke: 1.6);
    }
  }

  void _neck(Canvas c) {
    // neckerchief: knot and two tails
    final tails = Path()
      ..moveTo(94, 146)
      ..quadraticBezierTo(86, 160, 90, 172)
      ..lineTo(99, 160)
      ..lineTo(108, 172)
      ..quadraticBezierTo(114, 160, 106, 146)
      ..close();
    _shape(c, tails, _grad(const Rect.fromLTRB(86, 146, 114, 172), const [_red, _redDark], from: Alignment.topCenter, to: Alignment.bottomCenter),
        stroke: 1.6);
    final band = RRect.fromRectAndRadius(const Rect.fromLTRB(80, 134, 120, 148), const Radius.circular(7));
    c.drawRRect(band, _grad(band.outerRect, const [Color(0xFFD2493A), _red], from: Alignment.topCenter, to: Alignment.bottomCenter));
    c.drawRRect(band, _line..strokeWidth = 1.6);
    c.drawOval(Rect.fromCenter(center: const Offset(100, 148), width: 14, height: 11), _fill(_redDark));
    c.drawOval(Rect.fromCenter(center: const Offset(100, 148), width: 14, height: 11), _line..strokeWidth = 1.6);
  }

  void _head(Canvas c) {
    // ears
    for (final x in const [66.0, 134.0]) {
      final ear = Rect.fromCenter(center: Offset(x, 112), width: 13, height: 17);
      c.drawOval(ear, _fill(_skin));
      c.drawOval(ear, _line);
      c.drawArc(ear.deflate(3.5), x < 100 ? math.pi * .6 : -math.pi * .4, math.pi * .8, false, _line..color = _skinDark..strokeWidth = 1.6);
    }
    // face
    const face = Rect.fromLTRB(68, 78, 132, 144);
    final facePath = Path()..addRRect(RRect.fromRectAndCorners(face,
        topLeft: const Radius.elliptical(32, 28), topRight: const Radius.elliptical(32, 28),
        bottomLeft: const Radius.elliptical(32, 38), bottomRight: const Radius.elliptical(32, 38)));
    _shape(c, facePath, _radial(face, const [_skinLight, _skin, _skinDark], center: const Alignment(-.3, -.35), radius: 1.0));

    // neat beard along the jaw, under the face line
    final beard = Path()
      ..moveTo(69, 112)
      ..quadraticBezierTo(70, 140, 100, 146)
      ..quadraticBezierTo(130, 140, 131, 112)
      ..quadraticBezierTo(126, 130, 114, 134)
      ..quadraticBezierTo(100, 128, 86, 134)
      ..quadraticBezierTo(74, 130, 69, 112)
      ..close();
    c.drawPath(beard, _grad(const Rect.fromLTRB(69, 112, 131, 146), const [_hairLight, _hair], from: Alignment.topCenter, to: Alignment.bottomCenter));

    // sideburns peeking under the hat
    for (final flip in const [-1.0, 1.0]) {
      final p = Path()
        ..moveTo(100 + 31 * flip, 88)
        ..quadraticBezierTo(100 + 33 * flip, 100, 100 + 31 * flip, 112)
        ..lineTo(100 + 27 * flip, 108)
        ..quadraticBezierTo(100 + 27 * flip, 96, 100 + 25 * flip, 88)
        ..close();
      c.drawPath(p, _fill(_hair));
    }

    // rosy cheeks
    for (final x in const [80.0, 120.0]) {
      final r = Rect.fromCenter(center: Offset(x, 116), width: 15, height: 10);
      c.drawOval(r, _radial(r, const [Color(0x88F0806A), Color(0x00F0806A)], center: Alignment.center, radius: .6));
    }

    // eyebrows, raised and friendly
    for (final flip in const [-1.0, 1.0]) {
      final p = Path()
        ..moveTo(100 + 6 * flip, 92.5)
        ..quadraticBezierTo(100 + 13 * flip, 85, 100 + 21 * flip, 94.5)
        ..quadraticBezierTo(100 + 13 * flip, 88.5, 100 + 6 * flip, 95)
        ..close();
      c.drawPath(p, _fill(_hair));
      c.drawPath(p, _line..strokeWidth = 1.4..color = _hair);
    }

    // eyes with whites, iris and two highlights; [blink] squeezes them shut
    final open = 1 - blink.clamp(0.0, 1.0);
    for (final x in const [87.0, 113.0]) {
      if (open < .2) {
        c.drawArc(Rect.fromCenter(center: Offset(x, 103), width: 11, height: 6), math.pi * .1, math.pi * .8, false, _line..strokeWidth = 2.2);
        continue;
      }
      final eye = Rect.fromCenter(center: Offset(x, 103), width: 11, height: 13 * open);
      c.drawOval(eye, _fill(Colors.white));
      c.save();
      c.clipPath(Path()..addOval(eye));
      c.drawCircle(Offset(x + .8, 104), 4.4, _radial(Rect.fromCircle(center: Offset(x + .8, 104), radius: 4.4),
          const [Color(0xFF7A4A26), Color(0xFF3A2210)], center: Alignment.center, radius: .8));
      c.drawCircle(Offset(x + .8, 104), 2.2, _fill(const Color(0xFF1A0F07)));
      c.drawCircle(Offset(x + 2.2, 101.8), 1.5, _fill(Colors.white));
      c.drawCircle(Offset(x - .6, 106), .8, _fill(Colors.white));
      c.restore();
      c.drawOval(eye, _line..strokeWidth = 1.6);
    }

    // nose with a highlight
    final nose = Rect.fromCenter(center: const Offset(100, 114), width: 12, height: 10);
    c.drawOval(nose, _radial(nose, const [_skinLight, _skin, _skinDark], center: const Alignment(-.3, -.4), radius: .9));
    c.drawArc(nose, math.pi * .15, math.pi * .7, false, _line..strokeWidth = 1.5..color = const Color(0xFFB57A50));

    // open smile with teeth and tongue
    final mouth = Path()
      ..moveTo(89, 124)
      ..quadraticBezierTo(100, 127, 111, 124)
      ..quadraticBezierTo(108, 137, 100, 137)
      ..quadraticBezierTo(92, 137, 89, 124)
      ..close();
    c.drawPath(mouth, _fill(const Color(0xFF6E1F16)));
    c.save();
    c.clipPath(mouth);
    c.drawRect(const Rect.fromLTRB(86, 122, 114, 128.5), _fill(Colors.white));
    c.drawOval(Rect.fromCenter(center: const Offset(100, 137), width: 14, height: 9), _fill(const Color(0xFFE06A5C)));
    c.restore();
    c.drawPath(mouth, _line..strokeWidth = 1.6);

    // curled handlebar moustache
    final m = Path()
      ..moveTo(100, 119)
      ..cubicTo(94, 114, 84, 114, 78, 120)
      ..cubicTo(74, 124, 70, 121, 70, 117)
      ..cubicTo(66, 124, 74, 130, 82, 126)
      ..cubicTo(88, 124, 95, 124, 100, 122)
      ..cubicTo(105, 124, 112, 124, 118, 126)
      ..cubicTo(126, 130, 134, 124, 130, 117)
      ..cubicTo(130, 121, 126, 124, 122, 120)
      ..cubicTo(116, 114, 106, 114, 100, 119)
      ..close();
    c.drawPath(m, _grad(const Rect.fromLTRB(66, 114, 134, 130), const [_hairLight, _hair], from: Alignment.topCenter, to: Alignment.bottomCenter));
    c.drawPath(m, _line..strokeWidth = 1.2..color = _hair);
  }

  void _hat(Canvas c) {
    // pleated tube
    final tube = Path()
      ..moveTo(72, 86)
      ..lineTo(70, 54)
      ..lineTo(130, 54)
      ..lineTo(128, 86)
      ..close();
    const tr = Rect.fromLTRB(70, 50, 130, 90);
    _shape(c, tube, _grad(tr, const [_white, _cream], from: Alignment.centerLeft, to: Alignment.centerRight));
    for (final x in const [82.0, 94.0, 106.0, 118.0]) {
      c.drawLine(Offset(x, 58), Offset(x + (x - 100) * .04, 82), _line..strokeWidth = 1.1..color = const Color(0x99A8957A));
    }
    // puffy crown made of overlapping clouds
    final crown = Path();
    for (final o in const [
      (Offset(70, 46), 16.0),
      (Offset(86, 32), 19.0),
      (Offset(104, 26), 21.0),
      (Offset(122, 34), 18.0),
      (Offset(132, 48), 14.0),
      (Offset(100, 46), 22.0),
    ]) {
      crown.addOval(Rect.fromCircle(center: o.$1, radius: o.$2));
    }
    final cr = crown.getBounds();
    final merged = Path.combine(PathOperation.union, crown, Path()..addRect(const Rect.fromLTRB(70, 46, 130, 58)));
    _shape(c, merged, _radial(cr, const [_white, _white, _cream], center: const Alignment(-.3, -.5), radius: 1.0));
    // crease lines between the puffs
    for (final a in const [(Offset(84, 50), Offset(90, 40)), (Offset(104, 50), Offset(102, 38)), (Offset(120, 50), Offset(116, 42))]) {
      c.drawLine(a.$1, a.$2, _line..strokeWidth = 1.1..color = const Color(0x99A8957A));
    }
    // band
    final band = Path()
      ..moveTo(70, 80)
      ..quadraticBezierTo(100, 76, 130, 80)
      ..lineTo(130, 92)
      ..quadraticBezierTo(100, 88, 70, 92)
      ..close();
    _shape(c, band, _grad(const Rect.fromLTRB(70, 76, 130, 92), const [_white, _cream], from: Alignment.topCenter, to: Alignment.bottomCenter));
  }

  /// A white sleeve from [from] to [to], tapering, with a cuff near the hand.
  void _sleeve(Canvas c, Offset from, Offset to) {
    final d = to - from;
    final n = Offset(-d.dy, d.dx) / d.distance;
    final p = Path()
      ..moveTo((from + n * 12).dx, (from + n * 12).dy)
      ..lineTo((to + n * 8.5).dx, (to + n * 8.5).dy)
      ..lineTo((to - n * 8.5).dx, (to - n * 8.5).dy)
      ..lineTo((from - n * 12).dx, (from - n * 12).dy)
      ..close();
    final r = Rect.fromPoints(from, to).inflate(14);
    _shape(c, p, _grad(r, const [_white, _cream]));
    // cuff
    final cuff = to - d / d.distance * 7;
    c.drawLine(cuff + n * 9, cuff - n * 9, _line..strokeWidth = 1.6);
  }

  void _fist(Canvas c, Offset at) {
    final r = Rect.fromCircle(center: at, radius: 9.5);
    c.drawOval(r, _radial(r, const [_skinLight, _skin, _skinDark]));
    c.drawOval(r, _line);
    c.drawArc(r.deflate(3), math.pi * .9, math.pi * .7, false, _line..strokeWidth = 1.3..color = const Color(0xFFB57A50));
  }

  void _openHand(Canvas c, Offset at) {
    final palm = Rect.fromCenter(center: at, width: 24, height: 15);
    c.drawOval(palm, _radial(palm, const [_skinLight, _skin, _skinDark]));
    c.drawOval(palm, _line);
    final thumb = Rect.fromCenter(center: at + const Offset(-6, -9), width: 8, height: 11);
    c.drawOval(thumb, _fill(_skin));
    c.drawOval(thumb, _line);
  }

  void _ladle(Canvas c, Offset hand, double angle) {
    final dir = Offset(math.cos(angle), math.sin(angle));
    final tip = hand + dir * 46;
    final handle = Paint()
      ..strokeCap = StrokeCap.round
      ..strokeWidth = 6.5
      ..color = _ink;
    c.drawLine(hand - dir * 6, tip, handle);
    c.drawLine(hand - dir * 6, tip, handle
      ..strokeWidth = 4
      ..shader = LinearGradient(colors: const [_steel, _steelDark]).createShader(Rect.fromPoints(hand, tip).inflate(4)));
    // bowl: a deep half-circle cup, facing up
    final cup = Rect.fromCircle(center: tip, radius: 11);
    final bowl = Path()
      ..moveTo(cup.left, tip.dy)
      ..arcTo(cup, math.pi, -math.pi, false)
      ..close();
    _shape(c, bowl, _grad(cup, const [Colors.white, _steel, _steelDark], from: Alignment.topLeft, to: Alignment.bottomRight), stroke: 1.8);
    c.drawOval(Rect.fromCenter(center: tip, width: 22, height: 5), _fill(const Color(0xFFB8C0C7)));
    c.drawOval(Rect.fromCenter(center: tip, width: 22, height: 5), _line..strokeWidth = 1.4);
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
        p.lineTo(x + math.sin(k * .9 + phase * 6) * 8, y);
      }
      // a soft blurred wisp with a brighter core
      canvas.drawPath(
          p,
          Paint()
            ..style = PaintingStyle.stroke
            ..strokeWidth = 9
            ..strokeCap = StrokeCap.round
            ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 6)
            ..color = Color.fromRGBO(255, 248, 235, .35 * a));
      canvas.drawPath(
          p,
          Paint()
            ..style = PaintingStyle.stroke
            ..strokeWidth = 2.5
            ..strokeCap = StrokeCap.round
            ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 1.5)
            ..color = Color.fromRGBO(255, 250, 240, .6 * a));
    }
  }

  @override
  bool shouldRepaint(SteamPainter old) => old.t != t || old.opacity != opacity;
}
