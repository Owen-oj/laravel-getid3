<?php

namespace Owenoj\LaravelGetId3\Tests;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Owenoj\LaravelGetId3\GetId3;
use PHPUnit\Framework\TestCase;

class GetId3Test extends TestCase
{
    private string $fixturePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixturePath = 'getid3-test.wav';
        $this->createMinimalWav($this->fixturePath);
        $this->assertFileExists($this->fixturePath, 'WAV fixture was not created — check write permissions ');
    }

    protected function tearDown(): void
    {
        if (file_exists($this->fixturePath)) {
            unlink($this->fixturePath);
        }

        parent::tearDown();
    }

    public function test_from_disk_and_path_accepts_filesystem_instance(): void
    {
        $stream = fopen($this->fixturePath, 'rb');

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('size')->with('audio/test.wav')->willReturn(filesize($this->fixturePath));
        $filesystem->method('readStream')->with('audio/test.wav')->willReturn($stream);

        $getId3 = GetId3::fromUploadedFile(new UploadedFile($this->fixturePath, 'test.wav', 'audio/wav',
            filesize($this->fixturePath), false));

        $this->assertInstanceOf(GetId3::class, $getId3);

        fclose($stream);
    }

    public function test_extracts_file_format_from_wav(): void
    {
        $getId3 = new GetId3($this->fixturePath);

        $this->assertSame('wav', $getId3->getFileFormat());
    }

    public function test_has_audio_true_for_wav(): void
    {
        $getId3 = $this->getFileInfo();

        $this->assertTrue($getId3->hasAudio());
        $this->assertFalse($getId3->hasVideo());
    }

    public function test_is_audio_true_for_wav(): void
    {
        $getId3 = $this->getFileInfo();

        $this->assertTrue($getId3->isAudio());
        $this->assertFalse($getId3->isVideo());
    }

    public function test_get_sample_rate_returns_expected_value(): void
    {
        $getId3 = $this->getFileInfo();

        $this->assertSame(8000, $getId3->getSampleRate());
    }

    public function test_get_video_rotation_returns_clockwise_degrees(): void
    {
        foreach ([0, 90, 180, 270] as $degrees) {
            $path = tempnam(sys_get_temp_dir(), 'getid3');

            try {
                file_put_contents($path, $this->minimalMp4($degrees));

                $this->assertSame($degrees, (new GetId3($path))->getVideoRotation());
            } finally {
                unlink($path);
            }
        }
    }

    public function test_get_video_rotation_is_null_without_video(): void
    {
        $this->assertNull($this->getFileInfo()->getVideoRotation());
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function getFileInfo(): GetId3
    {
        $stream = fopen($this->fixturePath, 'rb');

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('size')->with('audio/test.wav')->willReturn(filesize($this->fixturePath));
        $filesystem->method('readStream')->with('audio/test.wav')->willReturn($stream);

        return GetId3::fromDiskAndPath($filesystem, 'audio/test.wav');
    }

    /**
     * Write a minimal valid PCM WAV file to $path.
     */
    private function createMinimalWav(string $path): void
    {
        $sampleRate = 8000;
        $numChannels = 1;
        $bitsPerSample = 8;

        $numSamples = 8000;

        $dataSize = $numSamples * $numChannels * ($bitsPerSample / 8);
        $byteRate = $sampleRate * $numChannels * ($bitsPerSample / 8);
        $blockAlign = $numChannels * ($bitsPerSample / 8);
        $chunkSize = 36 + $dataSize;

        $fp = fopen($path, 'wb');

        fwrite($fp, 'RIFF');
        fwrite($fp, pack('V', $chunkSize));
        fwrite($fp, 'WAVE');

        fwrite($fp, 'fmt ');
        fwrite($fp, pack('V', 16));
        fwrite($fp, pack('v', 1));
        fwrite($fp, pack('v', $numChannels));
        fwrite($fp, pack('V', $sampleRate));
        fwrite($fp, pack('V', $byteRate));
        fwrite($fp, pack('v', $blockAlign));
        fwrite($fp, pack('v', $bitsPerSample));

        fwrite($fp, 'data');
        fwrite($fp, pack('V', $dataSize));

        fwrite($fp, str_repeat("\x80", $dataSize));

        fclose($fp);
    }

    /**
     * Build a minimal MP4 whose only track carries the given rotation.
     */
    private function minimalMp4(int $degrees): string
    {
        $atom = fn (string $name, string $data) => pack('N', strlen($data) + 8).$name.$data;

        // Rotation is stored as a 3x3 matrix of cosines and sines
        $cos = (int) round(cos(deg2rad($degrees))) * 0x10000;
        $sin = (int) round(sin(deg2rad($degrees))) * 0x10000;
        $matrix = pack('N9', $cos, $sin, 0, -$sin, $cos, 0, 0, 0, 0x40000000);

        $movieHeader = pack('N5', 0, 0, 0, 1000, 1000).str_repeat("\0", 80);
        $trackHeader = pack('N6', 7, 0, 0, 1, 0, 1000).str_repeat("\0", 16).$matrix.pack('N2', 1920 << 16, 1080 << 16);

        return $atom('ftyp', 'isom'.pack('N', 0).'isom')
            .$atom('moov', $atom('mvhd', $movieHeader).$atom('trak', $atom('tkhd', $trackHeader)));
    }
}
