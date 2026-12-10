<?php
// Leitor mínimo de bases MaxMind DB (.mmdb), suficiente para a DB-IP City Lite. Sem dependências.
declare(strict_types=1);

final class Mmdb {
    private $f; private int $nodes; private int $rec; private int $treeSize; private int $dataStart; private int $ipv4Start = 0; private int $ipVersion;

    public function __construct(string $file) {
        $this->f = fopen($file, 'rb');
        if (!$this->f) throw new RuntimeException('mmdb');
        $size = filesize($file);
        $tail = min($size, 128 * 1024);
        fseek($this->f, $size - $tail);
        $buf = fread($this->f, $tail);
        $pos = strrpos($buf, "\xAB\xCD\xEFMaxMind.com");
        if ($pos === false) throw new RuntimeException('mmdb sem metadados');
        $meta = $this->decodeBuf($buf, $pos + 14, 0)[0];
        $this->nodes = (int)$meta['node_count'];
        $this->rec = (int)$meta['record_size'];
        $this->ipVersion = (int)$meta['ip_version'];
        $this->treeSize = intdiv($this->rec * 2, 8) * $this->nodes;
        $this->dataStart = $this->treeSize + 16;
        if ($this->ipVersion === 6) {
            $n = 0;
            for ($i = 0; $i < 96 && $n < $this->nodes; $i++) $n = $this->record($n, 0);
            $this->ipv4Start = $n;
        }
    }

    public function get(string $ip) {
        $bin = @inet_pton($ip);
        if ($bin === false) return null;
        $bits = strlen($bin) * 8;
        $node = ($bits === 32 && $this->ipVersion === 6) ? $this->ipv4Start : 0;
        for ($i = 0; $i < $bits && $node < $this->nodes; $i++) {
            $bit = (ord($bin[$i >> 3]) >> (7 - ($i & 7))) & 1;
            $node = $this->record($node, $bit);
        }
        if ($node <= $this->nodes) return null; // sem dado
        $off = $node - $this->nodes - 16;
        return $this->decodeAt($off);
    }

    private function record(int $node, int $side): int {
        $bytes = intdiv($this->rec * 2, 8);
        fseek($this->f, $node * $bytes);
        $b = fread($this->f, $bytes);
        switch ($this->rec) {
            case 24:
                $s = $side ? substr($b, 3, 3) : substr($b, 0, 3);
                return unpack('N', "\0" . $s)[1];
            case 28:
                if ($side === 0) return ((ord($b[3]) & 0xF0) << 20) | unpack('N', "\0" . substr($b, 0, 3))[1];
                return ((ord($b[3]) & 0x0F) << 24) | unpack('N', "\0" . substr($b, 4, 3))[1];
            case 32:
                return unpack('N', substr($b, $side * 4, 4))[1];
        }
        throw new RuntimeException('record_size não suportado');
    }

    // Decodifica no trecho de dados do arquivo (lê um bloco e segue ponteiros).
    private function decodeAt(int $off) {
        $chunk = 8192;
        fseek($this->f, $this->dataStart + $off);
        $buf = fread($this->f, $chunk);
        try { return $this->decodeBuf($buf, 0, $off)[0]; }
        catch (OutOfRangeException $e) {
            fseek($this->f, $this->dataStart + $off);
            $buf = fread($this->f, 1 << 20);
            return $this->decodeBuf($buf, 0, $off)[0];
        }
    }

    // $base = deslocamento do início de $buf no trecho de dados (para resolver ponteiros).
    private function decodeBuf(string $buf, int $p, int $base): array {
        if ($p >= strlen($buf)) throw new OutOfRangeException();
        $ctrl = ord($buf[$p++]);
        $type = $ctrl >> 5;
        if ($type === 1) { // ponteiro
            $ss = ($ctrl >> 3) & 3; $v = $ctrl & 7; $this->need($buf, $p, $ss + 1);
            if ($ss === 0) { $ptr = ($v << 8) | ord($buf[$p]); $p += 1; }
            elseif ($ss === 1) { $ptr = (($v << 16) | (ord($buf[$p]) << 8) | ord($buf[$p + 1])) + 2048; $p += 2; }
            elseif ($ss === 2) { $ptr = (($v << 24) | (ord($buf[$p]) << 16) | (ord($buf[$p + 1]) << 8) | ord($buf[$p + 2])) + 526336; $p += 3; }
            else { $ptr = unpack('N', substr($buf, $p, 4))[1]; $p += 4; }
            return [$this->decodeAt($ptr), $p];
        }
        if ($type === 0) { $this->need($buf, $p, 1); $type = 7 + ord($buf[$p++]); }
        $size = $ctrl & 31;
        if ($size >= 29) $this->need($buf, $p, $size - 28);
        if ($size === 29) { $size = 29 + ord($buf[$p++]); }
        elseif ($size === 30) { $size = 285 + unpack('n', substr($buf, $p, 2))[1]; $p += 2; }
        elseif ($size === 31) { $size = 65821 + unpack('N', "\0" . substr($buf, $p, 3))[1]; $p += 3; }
        switch ($type) {
            case 2: $this->need($buf, $p, $size); return [substr($buf, $p, $size), $p + $size];
            case 3: $this->need($buf, $p, 8); return [unpack('E', substr($buf, $p, 8))[1], $p + 8];
            case 4: $this->need($buf, $p, $size); return [substr($buf, $p, $size), $p + $size];
            case 5: case 6: case 9: case 10:
                $this->need($buf, $p, $size); $v = 0;
                for ($i = 0; $i < $size; $i++) $v = $v * 256 + ord($buf[$p + $i]);
                return [$v, $p + $size];
            case 8:
                $this->need($buf, $p, $size);
                $v = unpack('l', strrev(str_pad(substr($buf, $p, $size), 4, "\0", STR_PAD_LEFT)))[1];
                return [$v, $p + $size];
            case 7:
                $m = [];
                for ($i = 0; $i < $size; $i++) {
                    [$k, $p] = $this->decodeBuf($buf, $p, $base);
                    [$v, $p] = $this->decodeBuf($buf, $p, $base);
                    $m[$k] = $v;
                }
                return [$m, $p];
            case 11:
                $a = [];
                for ($i = 0; $i < $size; $i++) { [$v, $p] = $this->decodeBuf($buf, $p, $base); $a[] = $v; }
                return [$a, $p];
            case 14: return [$size !== 0, $p];
            case 15: $this->need($buf, $p, 4); return [unpack('G', substr($buf, $p, 4))[1], $p + 4];
        }
        throw new RuntimeException('tipo mmdb desconhecido ' . $type);
    }

    private function need(string $buf, int $p, int $n): void { if ($p + $n > strlen($buf)) throw new OutOfRangeException(); }
}
