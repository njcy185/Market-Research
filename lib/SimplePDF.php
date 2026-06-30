<?php
/**
 * 轻量级 PDF 生成器
 * 通过 GD 渲染文字为图片再嵌入 PDF，完美支持中文字体
 */
class SimplePDF
{
    private $pageW = 595.28;
    private $pageH = 841.89;
    private $objects = '';
    private $objectOffsets = [];
    private $objectCount = 0;
    private $images = [];
    private $contentStreams = [];

    /** 本地临时目录（避免 sys_get_temp_dir() 在 IIS 下无写入权限） */
    private static $localTmpDir = null;

    /**
     * 检测 GD 扩展是否可用
     */
    public static function isGDAvailable(): bool
    {
        return function_exists('imagecreatetruecolor')
            && function_exists('imagecreatefromjpeg')
            && function_exists('imagejpeg');
    }

    /**
     * 设置本地临时目录
     */
    public static function setTempDir(string $dir): void
    {
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        self::$localTmpDir = $dir;
    }

    /**
     * 获取可用的临时目录
     */
    private static function getTempDir(): string
    {
        if (self::$localTmpDir && is_writable(self::$localTmpDir)) {
            return self::$localTmpDir;
        }
        $sys = sys_get_temp_dir();
        if (is_writable($sys)) return $sys;
        // 最终回退到项目 uploads 目录
        $fallback = defined('PROJECT_ROOT') ? PROJECT_ROOT . '/uploads/tmp' : __DIR__ . '/../uploads/tmp';
        if (!is_dir($fallback)) @mkdir($fallback, 0755, true);
        return $fallback;
    }

    /**
     * 查找系统中可用的中文字体路径
     */
    public static function findCJKFont(): ?string
    {
        $candidates = [
            'C:/Windows/Fonts/simhei.ttf',
            'C:/Windows/Fonts/msyh.ttc',
            'C:/Windows/Fonts/simsun.ttc',
            'C:/Windows/Fonts/simkai.ttf',
            'C:/Windows/Fonts/mingliu.ttc',
            '/usr/share/fonts/truetype/wqy/wqy-zenhei.ttc',
            '/usr/share/fonts/truetype/wqy/wqy-microhei.ttc',
            '/usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc',
            '/usr/share/fonts/truetype/droid/DroidSansFallbackFull.ttf',
            '/System/Library/Fonts/PingFang.ttc',
            '/System/Library/Fonts/STHeiti Light.ttc',
        ];
        foreach ($candidates as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }
        return null;
    }

    /**
     * 将文字渲染为 GD 图像
     * @throws \RuntimeException 渲染失败时抛出
     */
    public function renderTextToImage(string $text, string $fontPath, int $fontSize, int $width, int &$outHeight): \GdImage
    {
        if (!self::isGDAvailable()) {
            throw new \RuntimeException('GD 扩展未启用，无法生成图片');
        }

        $lineHeight = (int)($fontSize * 1.7);
        $marginX = 30;
        $marginY = 30;
        $maxTextWidth = $width - $marginX * 2;

        // 计算自动换行
        $lines = $this->wrapText($text, $fontPath, $fontSize, $maxTextWidth);

        $outHeight = max(count($lines) * $lineHeight + $marginY * 2, 100);
        $img = @imagecreatetruecolor($width, $outHeight);
        if (!$img) {
            throw new \RuntimeException('无法创建图像画布（内存不足或尺寸无效）');
        }
        $white = imagecolorallocate($img, 255, 255, 255);
        $black = imagecolorallocate($img, 0, 0, 0);
        $gray  = imagecolorallocate($img, 100, 100, 100);
        imagefill($img, 0, 0, $white);

        $y = $marginY;
        foreach ($lines as $line) {
            if ($line === '') {
                $y += $lineHeight;
                continue;
            }
            @imagettftext($img, $fontSize, 0, $marginX, $y + $fontSize, $black, $fontPath, $line);
            $y += $lineHeight;
        }

        return $img;
    }

    /**
     * 自动换行（支持中英文混排）
     */
    private function wrapText(string $text, string $fontPath, int $fontSize, int $maxWidth): array
    {
        $lines = [];
        $paragraphs = explode("\n", $text);

        foreach ($paragraphs as $para) {
            $para = trim($para);
            if ($para === '') {
                $lines[] = '';
                continue;
            }

            $currentLine = '';
            $chars = preg_split('//u', $para, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($chars as $char) {
                $testLine = $currentLine . $char;
                $bbox = @imagettfbbox($fontSize, 0, $fontPath, $testLine);
                if ($bbox === false) {
                    // 字体渲染失败，按字符数粗略估算
                    $testWidth = mb_strlen($testLine) * $fontSize;
                } else {
                    $testWidth = $bbox[2] - $bbox[0];
                }
                if ($testWidth > $maxWidth && $currentLine !== '') {
                    $lines[] = $currentLine;
                    $currentLine = $char;
                } else {
                    $currentLine = $testLine;
                }
            }
            if ($currentLine !== '') {
                $lines[] = $currentLine;
            }
        }
        return $lines;
    }

    /**
     * 添加整页图片（文字渲染图 + 签名图合并）
     */
    public function addFullPageImage(\GdImage $baseImage, ?\GdImage $sigImage = null, int $sigW = 200, int $sigH = 80, int $pageNum = 1): void
    {
        if (!self::isGDAvailable()) {
            throw new \RuntimeException('GD 扩展未启用，无法合成图片');
        }

        $baseW = imagesx($baseImage);
        $baseH = imagesy($baseImage);
        $finalW = $baseW;
        $finalH = $baseH + ($sigImage ? $sigH + 60 : 0);

        $canvas = @imagecreatetruecolor($finalW, $finalH);
        if (!$canvas) {
            throw new \RuntimeException('无法创建 PDF 合成画布');
        }
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);

        // 拷贝文字区
        imagecopy($canvas, $baseImage, 0, 0, 0, 0, $baseW, $baseH);

        // 添加签名
        if ($sigImage) {
            $sigX = 60;
            $sigY = $baseH + 30;
            // 画签名框
            $gray = imagecolorallocate($canvas, 200, 200, 200);
            imagerectangle($canvas, $sigX - 2, $sigY - 2, $sigX + $sigW + 2, $sigY + $sigH + 2, $gray);
            $sigSrcW = imagesx($sigImage);
            $sigSrcH = imagesy($sigImage);
            imagecopyresampled($canvas, $sigImage, $sigX, $sigY, 0, 0, $sigW, $sigH, $sigSrcW, $sigSrcH);
            // 签名标签
            $fontSize = 11;
            $fontPath = self::findCJKFont();
            if ($fontPath) {
                $black = imagecolorallocate($canvas, 80, 80, 80);
                @imagettftext($canvas, $fontSize, 0, $sigX, $sigY + $sigH + 20, $black, $fontPath, '签字人签名');
                // 日期
                $dateStr = '签署日期：' . date('Y年m月d日');
                $dateBbox = @imagettfbbox($fontSize, 0, $fontPath, $dateStr);
                $dateW = $dateBbox ? ($dateBbox[2] - $dateBbox[0]) : 150;
                @imagettftext($canvas, $fontSize, 0, $finalW - $dateW - 60, $sigY + $sigH - 16, $black, $fontPath, $dateStr);
            }
        }

        $this->addImage($canvas, 0, 0, $this->pageW, $this->pageH * 0.9);
        imagedestroy($canvas);
    }

    /**
     * 添加图片到 PDF
     */
    private function addImage(\GdImage $gdImage, float $x, float $y, float $w, float $h): void
    {
        $iw = imagesx($gdImage);
        $ih = imagesy($gdImage);

        // 转为 JPEG — 使用项目本地临时目录，避免 IIS 无权限问题
        $tmpDir = self::getTempDir();
        $tmpFile = $tmpDir . '/pdfimg_' . uniqid() . '.jpg';
        $saved = @imagejpeg($gdImage, $tmpFile, 92);
        if (!$saved || !file_exists($tmpFile)) {
            // 回退：输出到内存再做后续处理
            ob_start();
            @imagejpeg($gdImage, null, 92);
            $imgData = ob_get_clean();
        } else {
            $imgData = file_get_contents($tmpFile);
            @unlink($tmpFile);
        }
        if (empty($imgData)) {
            throw new \RuntimeException('图片转码失败，无法生成 PDF');
        }

        $imgId = count($this->images) + 1;
        $this->images[] = [
            'id'   => $imgId,
            'data' => $imgData,
            'w'    => $iw,
            'h'    => $ih,
        ];

        $pdfY = $this->pageH - $y - $h;
        $this->contentStreams[] = "q {$w} 0 0 {$h} {$x} {$pdfY} cm /Im{$imgId} Do Q";
    }

    /**
     * 输出 PDF 字符串
     */
    public function outputPDF(): string
    {
        $this->objectCount = 0;
        // PDF 文件必须以此签名开头，否则阅读器会拒绝打开
        $this->objects = "%PDF-1.4\n";
        $this->objectOffsets = [];

        // 1: Catalog
        $catId = $this->newObj();
        // 2: Pages  
        $pagesId = $this->newObj();
        // 3: Page
        $pageId = $this->newObj();
        // 4: Content
        $contentId = $this->newObj();
        // 5: Font (standard for any text)
        $fontId = $this->newObj();

        // Image objects
        $imgObjIds = [];
        foreach ($this->images as $img) {
            $imgObjIds[$img['id']] = $this->newObj();
        }

        // --- Write objects ---

        // Catalog
        $this->writeObj($catId, "<< /Type /Catalog /Pages {$pagesId} 0 R >>");

        // Pages
        $this->writeObj($pagesId, "<< /Type /Pages /Kids [{$pageId} 0 R] /Count 1 >>");

        // Page
        $resXObj = '';
        foreach ($this->images as $img) {
            $resXObj .= "/Im{$img['id']} {$imgObjIds[$img['id']]} 0 R ";
        }
        $this->writeObj($pageId, "<< /Type /Page /Parent {$pagesId} 0 R /MediaBox [0 0 {$this->pageW} {$this->pageH}] /Contents {$contentId} 0 R /Resources << /Font << /F1 {$fontId} 0 R >> /XObject << {$resXObj} >> >> >>");

        // Content stream
        $streamContent = implode("\n", $this->contentStreams);
        $compressed = gzcompress($streamContent);
        $this->writeObj($contentId, "<< /Length " . strlen($compressed) . " /Filter /FlateDecode >>\nstream\n" . $compressed . "\nendstream");

        // Font (Helvetica standard)
        $this->writeObj($fontId, "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>");

        // Image objects
        foreach ($this->images as $img) {
            $objId = $imgObjIds[$img['id']];
            $this->writeObj($objId, "<< /Type /XObject /Subtype /Image /Width {$img['w']} /Height {$img['h']} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($img['data']) . " >>\nstream\n" . $img['data'] . "\nendstream");
        }

        // xref
        $xrefOffset = strlen($this->objects);
        $this->objects .= "xref\n";
        $this->objects .= "0 " . ($this->objectCount + 1) . "\n";
        $this->objects .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $this->objectCount; $i++) {
            $this->objects .= sprintf("%010d 00000 n \n", $this->objectOffsets[$i]);
        }

        // Trailer
        $this->objects .= "trailer\n";
        $this->objects .= "<< /Size " . ($this->objectCount + 1) . " /Root {$catId} 0 R >>\n";
        $this->objects .= "startxref\n{$xrefOffset}\n%%EOF\n";

        return $this->objects;
    }

    private function newObj(): int
    {
        $this->objectCount++;
        return $this->objectCount;
    }

    private function writeObj(int $id, string $data): void
    {
        // 在写入对象前记录其真实偏移量（解决 xref 表全部指向同一位置的问题）
        $this->objectOffsets[$id] = strlen($this->objects);
        $this->objects .= "{$id} 0 obj\n{$data}\nendobj\n";
    }
}
