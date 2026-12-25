<?php
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../lib/photos.php';

/** Orientation des photos : l'appareil enregistre l'image couchée et note dans l'EXIF comment la redresser. */
final class PhotosTest extends TestCase {
    protected function setUp(): void {
        if (!extension_loaded('gd')) $this->markTestSkipped('Extension gd absente');
    }

    /** JPEG 80×40 enregistré avec 4 coins de couleur : rouge, vert / bleu, blanc. */
    private static function jpeg(int $orientation, bool $intel): string {
        $img = imagecreatetruecolor(80, 40);
        foreach ([[0, 0, 0xFF0000], [40, 0, 0x00FF00], [0, 20, 0x0000FF], [40, 20, 0xFFFFFF]] as [$x, $y, $c]) {
            imagefilledrectangle($img, $x, $y, $x + 39, $y + 19, $c);
        }
        ob_start(); imagejpeg($img, null, 95); $jpeg = ob_get_clean();
        [$s, $l] = $intel ? ['v', 'V'] : ['n', 'N'];
        $exif = "Exif\0\0" . ($intel ? 'II' : 'MM') . pack($s, 42) . pack($l, 8) . pack($s, 1)
              . pack($s, 0x112) . pack($s, 3) . pack($l, 1) . pack($s, $orientation) . pack($s, 0) . pack($l, 0);
        $f = tempnam(sys_get_temp_dir(), 'jpg');
        file_put_contents($f, "\xFF\xD8\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2));
        return $f;
    }

    private static function coins(GdImage $img): string {
        $noms = '';
        $l = imagesx($img); $h = imagesy($img);
        foreach ([[.25, .25], [.75, .25], [.25, .75], [.75, .75]] as [$x, $y]) {
            $c = imagecolorat($img, (int)($l * $x), (int)($h * $y));
            $noms .= ['100' => 'R', '010' => 'V', '001' => 'B', '111' => 'W'][
                (int)(($c >> 16 & 255) > 127) . (int)(($c >> 8 & 255) > 127) . (int)(($c & 255) > 127)] ?? '?';
        }
        return $noms;
    }

    /** Coins attendus (haut gauche, haut droite, bas gauche, bas droite) pour chaque valeur de l'EXIF. */
    public static function orientations(): array {
        $attendus = [1 => 'RVBW', 2 => 'VRWB', 3 => 'WBVR', 4 => 'BWRV', 5 => 'RBVW', 6 => 'BRWV', 7 => 'WVBR', 8 => 'VWRB'];
        $cas = [];
        foreach ($attendus as $o => $coins) foreach ([true, false] as $intel) $cas["$o " . ($intel ? 'II' : 'MM')] = [$o, $intel, $coins];
        return $cas;
    }

    #[DataProvider('orientations')]
    public function test_photo_redressee(int $orientation, bool $intel, string $attendu): void {
        $f = self::jpeg($orientation, $intel);
        $this->assertSame($orientation, photo_orientation($f));
        $img = photo_redresser(imagecreatefromjpeg($f), $orientation);
        unlink($f);
        $this->assertSame($orientation >= 5 ? [40, 80] : [80, 40], [imagesx($img), imagesy($img)]);
        $this->assertSame($attendu, self::coins($img));
    }

    public function test_photo_sans_exif_laissee_telle_quelle(): void {
        $f = tempnam(sys_get_temp_dir(), 'jpg');
        imagejpeg(imagecreatetruecolor(10, 10), $f);
        $this->assertSame(1, photo_orientation($f));
        file_put_contents($f, "\xFF\xD8\xFF\xE1\x00\x20Exif\0\0II");
        $this->assertSame(1, photo_orientation($f));
        file_put_contents($f, 'pas une image');
        $this->assertSame(1, photo_orientation($f));
        unlink($f);
    }

    public function test_fond_blanc_sous_une_image_transparente(): void {
        $img = imagecreatetruecolor(20, 20);
        imagealphablending($img, false);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        $this->assertSame(0xFFFFFF, imagecolorat(photo_copier($img, 0, 0, 20, 20, 10, 10), 5, 5) & 0xFFFFFF);
    }

    public function test_chemins_de_photo(): void {
        foreach (['uploads/a.jpg', 'uploads/thumbs/a_thumb.jpg'] as $ok) $this->assertTrue(photo_chemin_valide($ok), $ok);
        foreach (['', 'config.php', '../config.php', 'uploads/../config.php', 'uploads/.htaccess', 'uploads/thumbs/../../x', 'uploads/a/b.jpg', 'uploads\\a.jpg'] as $ko) {
            $this->assertFalse(photo_chemin_valide($ko), $ko);
        }
    }

    public function test_tailles_ini(): void {
        $this->assertSame(128 * 1048576, octets_ini('128M'));
        $this->assertSame(1073741824, octets_ini('1G'));
        $this->assertSame(512, octets_ini('512'));
    }
}
