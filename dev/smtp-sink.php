<?php
// Minimal SMTP catcher for local tests: accepts every message and stores it as a .eml file.
// usage: php dev/smtp-sink.php <folder> [port=2525]
$dir = rtrim($argv[1] ?? sys_get_temp_dir() . '/plug-forms-mail', '/');
@mkdir($dir, 0777, true);
$port = (int)($argv[2] ?? 2525);
$server = stream_socket_server('tcp://127.0.0.1:' . $port, $errno, $errstr);
if (!$server) { fwrite(STDERR, "$errstr\n"); exit(1); }
while ($conn = stream_socket_accept($server, -1)) {
	fwrite($conn, "220 sink ready\r\n");
	$data = ''; $inData = false; $envelope = [];
	while (($line = fgets($conn)) !== false) {
		if ($inData) {
			if (rtrim($line, "\r\n") === '.') {
				file_put_contents($dir . '/' . microtime(true) . '.eml', implode("\n", $envelope) . "\n\n" . $data);
				$data = ''; $inData = false; $envelope = [];
				fwrite($conn, "250 OK queued\r\n");
			} else { $data .= $line; }
			continue;
		}
		$cmd = strtoupper(substr(trim($line), 0, 4));
		if ($cmd === 'EHLO' || $cmd === 'HELO') fwrite($conn, "250-sink\r\n250 OK\r\n");
		elseif ($cmd === 'MAIL' || $cmd === 'RCPT') { $envelope[] = trim($line); fwrite($conn, "250 OK\r\n"); }
		elseif ($cmd === 'DATA') { $inData = true; fwrite($conn, "354 go\r\n"); }
		elseif ($cmd === 'QUIT') { fwrite($conn, "221 bye\r\n"); break; }
		else fwrite($conn, "250 OK\r\n");
	}
	fclose($conn);
}
