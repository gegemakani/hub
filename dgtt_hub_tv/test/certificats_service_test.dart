import 'dart:io';

import 'package:dgtt_hub_tv/services/certificats_service.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

/// Certificat PUBLIC d'une autorité de test jetable (clé privée détruite à la génération).
const String _autoriteTest = '''
-----BEGIN CERTIFICATE-----
MIIBpDCCAUmgAwIBAgIUKP60VPZnYObWjedEnNYSe9k/6rUwCgYIKoZIzj0EAwIw
JzElMCMGA1UEAwwcREdUVCBURVNUIC0gYXV0b3JpdGUgamV0YWJsZTAeFw0yNjEx
MjYwNjEwNDdaFw0zNjExMjMwNjEwNDdaMCcxJTAjBgNVBAMMHERHVFQgVEVTVCAt
IGF1dG9yaXRlIGpldGFibGUwWTATBgcqhkjOPQIBBggqhkjOPQMBBwNCAASkaS2W
SKlhMMFnWN82M68wTgYpsX396O6LoW74wQvKfYw/aUKHjVmZS9a/K22wdbrdduZc
/xS3IQbQgXuaSkp0o1MwUTAdBgNVHQ4EFgQURnV9A425LFVpxCDHgjcflat3Yf4w
HwYDVR0jBBgwFoAURnV9A425LFVpxCDHgjcflat3Yf4wDwYDVR0TAQH/BAUwAwEB
/zAKBggqhkjOPQQDAgNJADBGAiEAkYQD1Q3MZj9DsD99S3bcZ3QFizFbkmuQ19wo
h7xDzjoCIQCIKaE/XQHrIRH85wNtHX4Bk2dfW9oXie+Kvmbr+9bnVQ==
-----END CERTIFICATE-----
''';

class _BundleTest extends CachingAssetBundle {
  _BundleTest(this._contenus);
  final Map<String, String> _contenus;

  @override
  Future<ByteData> load(String key) async {
    final contenu = _contenus[key];
    if (contenu == null) throw StateError('Asset absent : $key');
    final octets = Uint8List.fromList(contenu.codeUnits);
    return ByteData.view(octets.buffer);
  }
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('installe l\'autorité interne embarquée', () async {
    final contexte = SecurityContext(withTrustedRoots: false);
    final ok = await CertificatsService.installerAutoriteInterne(
      bundle: _BundleTest({CertificatsService.cheminAutorite: _autoriteTest}),
      contexte: contexte,
    );
    expect(ok, isTrue);
  });

  test('sans autorité embarquée : démarrage normal, autorités publiques seules', () async {
    final ok = await CertificatsService.installerAutoriteInterne(
      bundle: _BundleTest({}),
      contexte: SecurityContext(withTrustedRoots: false),
    );
    expect(ok, isFalse);
  });

  test('un fichier qui n\'est pas un certificat est ignoré sans planter', () async {
    final ok = await CertificatsService.installerAutoriteInterne(
      bundle: _BundleTest({CertificatsService.cheminAutorite: 'pas un certificat'}),
      contexte: SecurityContext(withTrustedRoots: false),
    );
    expect(ok, isFalse);
  });

  test('un certificat PEM corrompu est refusé sans planter', () async {
    final ok = await CertificatsService.installerAutoriteInterne(
      bundle: _BundleTest({
        CertificatsService.cheminAutorite:
            '-----BEGIN CERTIFICATE-----\nAAAA\n-----END CERTIFICATE-----\n',
      }),
      contexte: SecurityContext(withTrustedRoots: false),
    );
    expect(ok, isFalse);
  });

  test('aucun contournement de certificat dans le code de l\'application', () {
    final sources = Directory('lib')
        .listSync(recursive: true)
        .whereType<File>()
        .where((f) => f.path.endsWith('.dart'))
        .map((f) => f.readAsStringSync())
        .join('\n');
    expect(sources.contains('badCertificateCallback'), isFalse);
    expect(sources.contains('onBadCertificate'), isFalse);
  });
}
