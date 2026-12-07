<?php
declare(strict_types=1);

namespace Paheko;

class Exec
{
	protected ?string $cmd;
	protected ?string $stdin_str = null;
	protected ?string $stdout = null;
	protected ?string $stderr = null;

	protected array $params = [];

	protected array $binds = [
		'/bin'              => false,
		'/usr'              => false,
		'/lib'              => false,
		'/lib64'            => false,
		// Required for Java
		'/etc/alternatives' => false,
		SHARED_CACHE_ROOT   => false,
		// Required for chromium + for reading uploaded files
		'/tmp'              => true,
		CACHE_ROOT          => true,
	];

	const PDF_COMMANDS = [
		'chromium',
		'prince',
		'weasyprint',
	];

	protected bool $network = false;
	protected bool $print_stdout = false;
	protected bool $shell = false;
	protected bool $sandbox = false;

	protected int $timeout = 5;

	static public function quick(string $cmd, int $timeout = 20, ?int &$code = null): ?string
	{
		$e = new self($cmd);
		$e->setTimeout($timeout);
		$code = $e->run();
		return $e->getStdout();
	}

	static public function shell(string $cmd, int $timeout = 5, ?int $code = null): ?string
	{
		$e = new self($cmd);
		$e->toggleShell(true);
		$e->setTimeout($timeout);
		$code = $e->run();
		return $e->getStdout();
	}

	static public function findCommand(string $command): ?string
	{
		if (PHP_OS_FAMILY === 'Windows') {
			$result = strtok(Exec::shell('where ' . $command, 1) ?? '', "\n");
			strtok('');
		}
		else {
			$result = Exec::shell('which ' . $command, 1);
		}

		return trim((string)$result) ?: null;
	}

	public function __construct($cmd = null, int $timeout = 5)
	{
		if (FILE_STORAGE_BACKEND === 'FileSystem') {
			// Allow access to locally stored files, but read-only
			$this->binds[FILE_STORAGE_CONFIG] = false;
		}

		$this->cmd = $cmd;
		$this->timeout = $timeout;
	}

	public function toggleNetworkAccess(bool $enable): void
	{
		$this->network = $enable;
	}

	public function togglePrintStdout(bool $enable): void
	{
		$this->print_stdout = $enable;
	}

	public function toggleShell(bool $enable): void
	{
		$this->shell = $enable;
	}

	public function toggleSandbox(bool $enable): void
	{
		$this->sandbox = $enable;
	}

	public function setStdin(string $str): void
	{
		$this->stdin_str = $str;
	}

	public function setTimeout(int $timeout): void
	{
		$this->timeout = $timeout;
	}

	public function setCommand(string $str): void
	{
		$this->cmd = $str;
	}

	public function addParam(string $str): void
	{
		$this->params[] = $str;
	}

	public function addParams(array $params): void
	{
		foreach ($params as $param) {
			$this->addParam($param);
		}
	}

	public function getParams(): array
	{
		return $this->params;
	}

	public function addBind(string $path, bool $write = false): void
	{
		$this->binds[$path] = $write;
	}

	static public function transformCommandStringToArray(string $command): array
	{
		$args = [];
		$current = '';
		$len = strlen($command);

		$state = 'normal';

		for ($i = 0; $i < $len; $i++) {
			$c = $command[$i];

			switch ($state) {
				case 'normal':
					if (ctype_space($c)) {
						if ($current !== '') {
							$args[] = $current;
							$current = '';
						}
					} elseif ($c === "'") {
						$state = 'single';
					} elseif ($c === '"') {
						$state = 'double';
					} elseif ($c === '\\') {
						if (++$i < $len) {
							$current .= $command[$i];
						}
					} else {
						$current .= $c;
					}
					break;

				case 'single':
					if ($c === "'") {
						$state = 'normal';
					} else {
						$current .= $c;
					}
					break;

				case 'double':
					if ($c === '"') {
						$state = 'normal';
					} elseif ($c === '\\') {
						if (
							$i + 1 < $len
							&& str_contains('"\\$`', $command[$i + 1])
						) {
							$current .= $command[++$i];
						} else {
							$current .= '\\';
						}
					} else {
						$current .= $c;
					}
					break;
			}
		}

		if ($state !== 'normal') {
			throw new \LogicException('Unclosed quote');
		}

		if ($current !== '') {
			$args[] = $current;
		}

		return $args;
	}

	protected function escapeArgs(array $args): array
	{
		$out = [];

		foreach ($args as $i => $arg) {
			if ($i === 0) {
				$arg = escapeshellcmd($arg);
			}
			else {
				$is_opt = substr($arg, 0, 1) === '-';
				$opt_separator = $is_opt ? strpos($arg, '=') : null;

				// Escape option value
				if ($opt_separator) {
					$arg = substr($arg, 0, $opt_separator + 1) . self::escapeshellarg(substr($arg, $opt_separator + 1));
				}
				// Escape argument (not an option)
				elseif (!$is_opt) {
					$arg = self::escapeshellarg($arg);
				}
			}

			$out[] = $arg;
		}

		return $out;
	}

	protected function getRawCommand()
	{
		$cmd = $this->cmd;

		// Transform command to array
		// In most cases we don't want to open bash,
		// for this we need to pass the command as an array, unescaped
		// this is a security feature, as this doesn't allow to run other commands
		// (eg. command injection in arguments) or other weird things.
		// This is because when using an array, proc_open is calling execve directly
		if (!$this->shell) {
			if (false === strpos($cmd, ' ')) {
				$cmd = [$cmd];
			}
			else {
				$cmd = self::transformCommandStringToArray($cmd);
			}

			$cmd = array_merge($cmd, $this->params);
		}
		// append arguments to string
		else {
			$cmd = escapeshellcmd($cmd);
			$cmd .= trim(' ' . implode(' ', $this->escapeArgs($this->params)));
		}

		if ($this->sandbox && !empty(EXECUTION_JAIL)) {
			$prefix = $this->getSandboxArgs();

			if ($this->shell) {
				$prefix = $this->escapeArgs($prefix);
				$cmd = implode(' ', $prefix) . ' ' . $cmd;
			}
			else {
				$cmd = array_merge($prefix, $cmd);
			}
		}

		return $cmd;
	}

	public function getCommand(): string
	{
		$cmd = $this->getRawCommand();

		if (is_array($cmd)) {
			$cmd = $this->escapeArgs($cmd);
			$cmd = implode(' ', $cmd);
		}

		return $cmd;
	}

	public function run(bool $throw_exception = false): int
	{
		$cmd = $this->getRawCommand();

		$this->stdout = null;
		$this->stderr = null;

		$code = self::exec($cmd, $this->timeout, $this->stdin_str,
			function ($data) {
				if ($this->print_stdout) {
					echo $data;
				}
				else {
					$this->stdout ??= '';
					$this->stdout .= $data;
				}
			},
			function ($data) {
				$this->stderr ??= '';
				$this->stderr .= $data;
			}
		);

		if ($code && $throw_exception) {
			$msg = $this->stderr ?? '';
			$msg .= "\n" . ($this->stdout ?? '');
			$msg = trim($msg);

			if ($msg === '') {
				$msg = 'Command failed with code ' . $code;
			}

			$msg .= "\n→ " . $cmd;

			throw new \RuntimeException($msg, $code);
		}

		return $code;
	}

	public function getStdout(): ?string
	{
		return $this->stdout;
	}

	public function getStderr(): ?string
	{
		return $this->stderr;
	}

	public function hasCommand(): bool
	{
		return !empty($this->cmd);
	}

	public function getCommandName(): string
	{
		return $this->cmd;
	}

	protected function getSandboxArgs(): ?array
	{
		if (EXECUTION_JAIL !== 'bubblewrap') {
			throw new \LogicException('Unknown execution jail: ' . EXECUTION_JAIL);
		}

		$binds = $this->binds;

		// Use Bubblewrap to jail running apps
		// https://jvns.ca/blog/2022/06/28/some-notes-on-bubblewrap/
		// In some distant future, using nsjail might be better (more options: timeout, network),
		// but it's not in Debian yet, see https://bugs.debian.org/964199
		$args = [
			'--clearenv',
			'--new-session',
			'--die-with-parent',
			'--unshare-all',
			'--hostname',
			'local',
			'--proc',
			'/proc',
			'--dev',
			'/dev',
			'--chdir',
			realpath(CACHE_ROOT),
		];

		if ($this->network) {
			$args[] = '--share-net';
		}

		$name = strtok($this->cmd, ' ');
		strtok('');

		if (in_array($name, self::PDF_COMMANDS)) {
			// Required for prince, Chromium, etc. for font config
			$binds['/etc/fonts'] = false;
			$binds['/var/cache/fontconfig'] = true;

			if ($name === 'prince' && PRINCE_LICENSE_FILE) {
				$binds[PRINCE_LICENSE_FILE] = false;
			}

			// Only allow network access when required (PDF processors)
			// TODO: restrict network access to some vhosts, see https://jvns.ca/blog/2022/06/28/some-notes-on-bubblewrap/
			if (!$this->network) {
				$args[] = '--share-net';
			}
		}

		if ($name === 'chromium') {
			$binds['/etc/chromium.d'] = false;
		}

		// Sort binds in order
		asort($binds, SORT_STRING);

		foreach ($binds as $path => $write) {
			if (!is_readable($path)) {
				throw new \LogicException('Cannot read bind path: ' . $path);
			}

			$args[] = $write ? '--bind' : '--ro-bind';
			$args[] = $path;
		}

		return array_merge(['bwrap'], $args);
	}

	/**
	 * Escape a command-line argument, because escapeshellarg is stripping UTF-8 characters (d'oh)
	 * @see https://markushedlund.com/dev/php-escapeshellarg-with-unicodeutf-8-support/
	 */
	static public function escapeshellarg(string $arg): string
	{
		if (PHP_OS_FAMILY === 'Windows') {
			return '"' . str_replace(array('"', '%'), array('', ''), $arg) . '"';
		}
		else {
			return "'" . str_replace("'", "'\\''", $arg) . "'";
		}
	}


	/**
	 * Execute a system command with a timeout, handling STDIN, STDOUT and STDERR with callbacks (asynchronous)
	 *
	 * @var string $cmd Command to run
	 * @var integer $timeout Timeout after which the command should be killed (in seconds)
	 * @var string|null|callable $stdin If this is a callback function, then it will be called until it returns NULL,
	 * and its return will be sent to STDIN. If this is a string, it will be sent as STDIN. If NULL, no STDIN will be sent.
	 * @var null|callable $stdout STDOUT callback, receiving output string as first parameter.
	 * @var null|callable $stdout STDERR callback, receiving error string as first parameter.
	 * @return int Command status code
	 *
	 * @see https://blog.dubbelboer.com/2012/08/24/execute-with-timeout.html
	 */
	static public function exec($cmd, int $timeout, $stdin, ?callable $stdout, ?callable $stderr = null): int
	{
		if (!function_exists('proc_open')
			|| !function_exists('proc_terminate')
			|| preg_match('/proc_(?:open|terminate|get_status|close)/', ini_get('disable_functions'))) {
			throw new \RuntimeException('Execution of system commands is disabled.');
		}

		if (!is_string($cmd) && !is_array($cmd)) {
			throw new \InvalidArgumentException('Invalid command type: ' . get_debug_type($cmd));
		}

		if (is_array($cmd)) {
			$parts = array_map(fn($v) => '"' . $v . '"', $cmd);
			$cmd_str = implode(', ', $parts);

			// Just to check
			if (in_array('2>&1', $cmd, true) || in_array('&', $cmd, true) || in_array('>', $cmd, true)) {
				throw new \InvalidArgumentException('Cannot use bash redirects when argument is an array: ' . $cmd_str);
			}
		}
		else {
			$cmd_str = $cmd;
		}

		$descriptorspec = [
			0 => ["pipe", "r"], // stdin is a pipe that the child will read from
			1 => ["pipe", "w"], // stdout is a pipe that the child will write to
			2 => ['pipe', 'w'], // stderr
		];

		$process = proc_open($cmd, $descriptorspec, $pipes);

		if (!is_resource($process)) {
			throw new \RuntimeException('Cannot execute command: ' . $cmd_str);
		}

		// $pipes now looks like this:
		// 0 => writeable handle connected to child stdin
		// 1 => readable handle connected to child stdout

		// Set to non-blocking
		stream_set_blocking($pipes[0], false);
		stream_set_blocking($pipes[1], false);
		stream_set_blocking($pipes[2], false);

		$timeout_ms = $timeout * 1000000; // in microseconds

		$code = 0;
		$stdin_buffer = null;
		$status = null;

		// Nothing for STDIN, close the pipe
		if (null === $stdin) {
			fclose($pipes[0]);
			$pipes[0] = null;
		}

		while (!$timeout || $timeout_ms > 0) {
			$start = microtime(true);

			// Wait until we can read or write, or until the timer expires
			$read  = [$pipes[1]];
			$write = $pipes[0] !== null ? [$pipes[0]] : null;
			$other = null;

			if (null !== $stderr) {
				$read[] = $pipes[2];
			}

			// Wait every 0.5 seconds
			if (!stream_select($read, $write, $other, 0, 500000)) {
				continue;
			}

			// Write to STDIN
			if ($write && count($write)) {
				if (null === $stdin_buffer) {
					if (is_callable($stdin)) {
						$stdin_buffer = $stdin();
					}
					elseif (null === $stdin) {
						throw new \LogicException('STDIN string has been sent');
					}
					else {
						$stdin_buffer = $stdin;
						$stdin = null;
					}
				}

				// Close pipe if STDIN function returned NULL,
				// or if STDIN string has been written
				$close = $stdin_buffer === null;

				// Progressively write to STDIN, until input is empty
				if (null !== $stdin_buffer) {
					$written = fwrite($pipes[0], $stdin_buffer);

					if ($written !== strlen($stdin_buffer)) {
						$stdin_buffer = substr($stdin_buffer, $written);
					}
					else {
						$close = true;
					}
				}

				if ($close) {
					fclose($pipes[0]);
					$pipes[0] = null;
					$stdin_buffer = null;
				}
			}

			// Get the status of the process.
			// Do this before we read from the stream,
			// this way we can't lose the last bit of output if the process dies between these functions.
			$status = proc_get_status($process);

			// We must get the exit code when it is sent, or we won't be able to get it later
			if ($status['exitcode'] > -1) {
				$code = $status['exitcode'];
			}

			// Read the contents from the buffer.
			// This function will always return immediately as the stream is non-blocking.
			if (in_array($pipes[1], $read, true)) {
				$value = stream_get_contents($pipes[1]);

				if (null !== $stdout) {
					$stdout($value);
				}
			}

			if (in_array($pipes[2], $read, true)) {
				$value = stream_get_contents($pipes[2]);

				if (null !== $stderr) {
					$stderr($value);
				}
			}

			if (!$status['running']) {
				// Break from this loop if the process exited before the timeout.
				break;
			}

			// Subtract the number of microseconds that we waited.
			$timeout_ms -= (microtime(true) - $start) * 1000000;
		}

		fclose($pipes[1]);
		fclose($pipes[2]);

		if ($status['running']) {
			proc_terminate($process, 9);
			throw new \OverflowException(sprintf("Command killed after taking more than %d seconds: \n%s", $timeout, $cmd_str));
		}

		proc_close($process);

		return $code;
	}
}
