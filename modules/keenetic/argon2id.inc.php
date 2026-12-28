<?php
/**
* Pure PHP Argon2id (RFC 9106, version 0x13, one lane) for PHP without sodium.
* Requires 64-bit PHP. Suitable for small memory costs only.
*/
class keenetic_argon2id {

	private static $sigma = array(
		array(0,1,2,3,4,5,6,7,8,9,10,11,12,13,14,15), array(14,10,4,8,9,15,13,6,1,12,0,2,11,7,5,3),
		array(11,8,12,0,5,2,15,13,10,14,3,6,7,1,9,4), array(7,9,3,1,13,12,11,14,2,6,5,10,4,0,15,8),
		array(9,0,5,7,2,4,10,15,14,1,11,12,6,8,3,13), array(2,12,6,10,0,11,8,3,4,13,7,5,15,14,1,9),
		array(12,5,1,15,14,13,4,10,0,7,6,3,9,2,8,11), array(13,11,7,14,12,1,3,9,5,0,15,4,8,6,2,10),
		array(6,15,14,9,11,3,0,8,12,2,13,7,1,4,10,5), array(10,2,8,4,7,6,1,5,15,11,9,14,3,12,13,0),
		array(0,1,2,3,4,5,6,7,8,9,10,11,12,13,14,15), array(14,10,4,8,9,15,13,6,1,12,0,2,11,7,5,3));
	private static $quads = array(array(0,4,8,12), array(1,5,9,13), array(2,6,10,14), array(3,7,11,15),
		array(0,5,10,15), array(1,6,11,12), array(2,7,8,13), array(3,4,9,14));

	// 64-bit addition without overflow to float
	private static function add($a, $b) {
		$lo = ($a & 0xFFFFFFFF) + ($b & 0xFFFFFFFF);
		return ((($a >> 32) + ($b >> 32) + ($lo >> 32)) << 32) | ($lo & 0xFFFFFFFF);
	}

	private static function rotr($x, $n) {
		return (($x >> $n) & (PHP_INT_MAX >> ($n - 1))) | ($x << (64 - $n));
	}

	// a + b + 2 * low32(a) * low32(b)
	private static function mix($a, $b) {
		$al = $a & 0xFFFFFFFF;
		$product = self::add($al * ($b & 0xFFFF), ($al * (($b >> 16) & 0xFFFF)) << 16);
		return self::add(self::add($a, $b), $product << 1);
	}

	public static function blake2b($data, $size) {
		$iv = array(0x6a09e667 << 32 | 0xf3bcc908, 0xbb67ae85 << 32 | 0x84caa73b, 0x3c6ef372 << 32 | 0xfe94f82b,
			0xa54ff53a << 32 | 0x5f1d36f1, 0x510e527f << 32 | 0xade682d1, 0x9b05688c << 32 | 0x2b3e6c1f,
			0x1f83d9ab << 32 | 0xfb41bd6b, 0x5be0cd19 << 32 | 0x137e2179);
		$h = $iv;
		$h[0] ^= 0x01010000 ^ $size;
		$length = strlen($data);
		$count = max(1, (int)ceil($length / 128));
		for ($n = 0; $n < $count; $n++) {
			$last = $n == $count - 1;
			$m = array_values(unpack('P16', str_pad(substr($data, $n * 128, 128), 128, "\0")));
			$v = array_merge($h, $iv);
			$v[12] ^= $last ? $length : ($n + 1) * 128;
			if ($last) $v[14] = ~$v[14];
			foreach (self::$sigma as $s) {
				foreach (self::$quads as $i => $q) {
					list($a, $b, $c, $d) = $q;
					$v[$a] = self::add(self::add($v[$a], $v[$b]), $m[$s[2 * $i]]);
					$v[$d] = self::rotr($v[$d] ^ $v[$a], 32);
					$v[$c] = self::add($v[$c], $v[$d]);
					$v[$b] = self::rotr($v[$b] ^ $v[$c], 24);
					$v[$a] = self::add(self::add($v[$a], $v[$b]), $m[$s[2 * $i + 1]]);
					$v[$d] = self::rotr($v[$d] ^ $v[$a], 16);
					$v[$c] = self::add($v[$c], $v[$d]);
					$v[$b] = self::rotr($v[$b] ^ $v[$c], 63);
				}
			}
			for ($i = 0; $i < 8; $i++) $h[$i] ^= $v[$i] ^ $v[$i + 8];
		}
		return substr(self::pack64($h), 0, $size);
	}

	private static function pack64($words) {
		$out = '';
		foreach ($words as $w) $out .= pack('P', $w);
		return $out;
	}

	// variable-length hash H'
	private static function longHash($data, $size) {
		$data = pack('V', $size) . $data;
		if ($size <= 64) return self::blake2b($data, $size);
		$v = self::blake2b($data, 64);
		$out = substr($v, 0, 32);
		for ($left = $size - 32; $left > 64; $left -= 32) {
			$v = self::blake2b($v, 64);
			$out .= substr($v, 0, 32);
		}
		return $out . self::blake2b($v, $left);
	}

	private static function permute(&$z, $idx) {
		foreach (self::$quads as $q) {
			$ia = $idx[$q[0]]; $ib = $idx[$q[1]]; $ic = $idx[$q[2]]; $id = $idx[$q[3]];
			$a = $z[$ia]; $b = $z[$ib]; $c = $z[$ic]; $d = $z[$id];
			$a = self::mix($a, $b); $d = self::rotr($d ^ $a, 32);
			$c = self::mix($c, $d); $b = self::rotr($b ^ $c, 24);
			$a = self::mix($a, $b); $d = self::rotr($d ^ $a, 16);
			$c = self::mix($c, $d); $b = self::rotr($b ^ $c, 63);
			$z[$ia] = $a; $z[$ib] = $b; $z[$ic] = $c; $z[$id] = $d;
		}
	}

	private static function compress($x, $y) {
		$r = array();
		for ($i = 0; $i < 128; $i++) $r[$i] = $x[$i] ^ $y[$i];
		$z = $r;
		for ($i = 0; $i < 8; $i++) self::permute($z, range(16 * $i, 16 * $i + 15));
		for ($i = 0; $i < 8; $i++) {
			$idx = array();
			for ($j = 0; $j < 8; $j++) {
				$idx[] = 16 * $j + 2 * $i;
				$idx[] = 16 * $j + 2 * $i + 1;
			}
			self::permute($z, $idx);
		}
		for ($i = 0; $i < 128; $i++) $z[$i] ^= $r[$i];
		return $z;
	}

	public static function hash($password, $salt, $iterations, $memory, $size) {
		$h0 = self::blake2b(pack('V6', 1, $size, $memory, $iterations, 0x13, 2)
			. pack('V', strlen($password)) . $password . pack('V', strlen($salt)) . $salt . pack('V2', 0, 0), 64);
		$segment = intdiv($memory, 4);
		$total = $segment * 4;
		$blocks = array();
		for ($i = 0; $i < 2; $i++) $blocks[$i] = array_values(unpack('P128', self::longHash($h0 . pack('V2', $i, 0), 1024)));
		$zero = array_fill(0, 128, 0);
		for ($pass = 0; $pass < $iterations; $pass++) {
			for ($slice = 0; $slice < 4; $slice++) {
				$independent = $pass == 0 && $slice < 2;
				$input = $zero;
				$addresses = $zero;
				if ($independent) {
					$input[0] = $pass; $input[2] = $slice; $input[3] = $total; $input[4] = $iterations; $input[5] = 2;
				}
				for ($i = 0; $i < $segment; $i++) {
					if ($independent && $i % 128 == 0) {
						$input[6]++;
						$addresses = self::compress($zero, self::compress($zero, $input));
					}
					$pos = $slice * $segment + $i;
					if ($pass == 0 && $pos < 2) continue;
					$prev = $blocks[$pos == 0 ? $total - 1 : $pos - 1];
					$j1 = ($independent ? $addresses[$i % 128] : $prev[0]) & 0xFFFFFFFF;
					$area = $pass == 0 ? $pos - 1 : $total - $segment + $i - 1;
					$start = $pass == 0 ? 0 : (($slice + 1) % 4) * $segment;
					$ref = ($start + $area - 1 - self::mulHigh($area, self::mulHigh($j1, $j1))) % $total;
					$new = self::compress($prev, $blocks[$ref]);
					if ($pass > 0) for ($k = 0; $k < 128; $k++) $new[$k] ^= $blocks[$pos][$k];
					$blocks[$pos] = $new;
				}
			}
		}
		return self::longHash(self::pack64($blocks[$total - 1]), $size);
	}

	// high 32 bits of a 32x32 bit product
	private static function mulHigh($a, $b) {
		return ($a * ($b >> 16) + (($a * ($b & 0xFFFF)) >> 16)) >> 16;
	}
}
