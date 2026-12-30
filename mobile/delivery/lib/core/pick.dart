import 'package:flutter/services.dart';
import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';

import 'api.dart';
import 'theme.dart';
import 'widgets.dart';

/// A photo from the camera or the gallery: small enough for a slow network, clear enough to look at.
Future<Uint8List?> pickPhoto(BuildContext context, {double longest = 1400}) async {
  final from = await sheet<ImageSource>(
    context,
    (context) => Column(mainAxisSize: MainAxisSize.min, children: [
      for (final (source, label, icon) in const [(ImageSource.camera, 'صور هسه', Icons.photo_camera_outlined), (ImageSource.gallery, 'اختار من الصور', Icons.photo_library_outlined)])
        ListTile(contentPadding: const EdgeInsets.symmetric(horizontal: 24), leading: Icon(icon, color: context.c.brand), title: Text(label, style: const TextStyle(fontWeight: FontWeight.w600)), onTap: () => Navigator.pop(context, source)),
      const SizedBox(height: 16),
    ]),
  );
  if (from == null) return null;
  try {
    final file = await ImagePicker().pickImage(source: from, maxWidth: longest, maxHeight: longest, imageQuality: 82);
    return await file?.readAsBytes();
  } on PlatformException {
    if (context.mounted) toast(context, 'ما كدرنا نفتح الكاميرا أو الصور. اسمح للتطبيق من إعدادات الموبايل.', bad: true);
    return null;
  }
}

/// The photo as a form sends it.
Upload photoUpload(String field, Uint8List bytes) => (field: field, name: bytes.length > 3 && bytes[0] == 0x89 ? '$field.png' : '$field.jpg', bytes: bytes);
