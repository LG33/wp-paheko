<?php
declare(strict_types=1);

namespace Paheko;

use Paheko\Users\Session;

use KD2\ErrorManager;

/**
 * PDF creation from HTML
 */
class PDF
{
	const STREAM_SUPPORTED = ['prince', 'weasyprint'];

	static protected ?string $path;
	static protected ?string $command;
	static protected bool $has_plugin;
	static protected array $args = [];

	protected string $html;
	public Exec $exec;

	static public function isSupported(): bool
	{
		self::detectSupport();

		return self::$has_plugin || self::$command !== null;
	}

	static public function getCommand(): ?string
	{
		self::detectSupport();
		return self::$command;
	}

	static protected function detectSupport(): void
	{
		if (isset(self::$has_plugin)) {
			return;
		}

		self::$has_plugin = Plugins::hasSignal('pdf.create');

		$cmd = PDF_COMMAND;

		if ($cmd === 'auto') {
			// Try to find a local executable
			$list = ['prince', 'chromium', 'weasyprint'];
			$cmd = null;

			foreach ($list as $program) {
				if ($cmd = Exec::findCommand($program)) {
					break;
				}
			}
		}

		if ($cmd === null) {
			self::$command = null;
			return;
		}

		if (false !== strpos($cmd, ' ')) {
			// If arguments were passed in PDF_COMMAND, parse the now
			$args = Exec::transformCommandStringToArray($cmd);
			$cmd = array_shift($args);
			self::$args = $args;
		}

		self::$path = dirname($cmd);

		if (self::$path === '.') {
			self::$path = '';
		}

		$cmd = basename($cmd);

		if ($cmd === 'prince') {
			if (PRINCE_LICENSE_FILE) {
				self::$args[] = '--license-file';
				self::$args[] = PRINCE_LICENSE_FILE;
			}

			// Don't allow access to local files
			self::$args[] = '--no-local-files';

			// 3 seconds timeout is plenty enough to fetch localhost resources, right?
			self::$args[] = '--http-timeout=3';

			// Add organization name as author
			self::$args[] = '--pdf-author';
			self::$args[] = Config::getInstance()->org_name;
		}
		elseif ($cmd === 'weasyprint') {
			self::$args[] = '--encoding';
			self::$args[] = 'utf-8';
		}
		elseif ($cmd === 'chromium') {
			self::$args[] = '--headless';
			self::$args[] = '--timeout=5000';
			self::$args[] = '--disable-gpu';
			self::$args[] = '--run-all-compositor-stages-before-draw';
			self::$args[] = '--no-pdf-header-footer';
			self::$args[] = '--print-to-pdf-no-header';
		}

		self::$command = $cmd;
	}

	public function __construct(string $html)
	{
		if (!self::isSupported()) {
			if (PDF_COMMAND === null) {
				throw new UserException('Génération de PDF désactivée');
			}

			throw new UserException('Aucun programme de création de PDF trouvé, merci d\'en installer un : https://fossil.kd2.org/paheko/wiki?name=Configuration');
		}

		$html = $this->filterHTML($html);
		$html = self::appendCookieToURLs($html);
		$this->html = $html;
		$this->exec = new Exec;
		$this->exec->setCommand((self::$path ? self::$path . '/' : '') . self::$command);
		$this->exec->addParams(self::$args);
	}

	public function setProfile(string $profile): bool
	{
		if (self::$command === 'prince') {
			$this->exec->addParam('--pdf-profile=' . $profile);
		}
		elseif (self::$command === 'weasyprint') {
			$this->exec->addParam('--pdf-variant=' . strtolower($profile));
		}
		else {
			return false;
		}

		return true;
	}

	public function setXMP(string $path): bool
	{
		if (self::$command === 'prince') {
			$this->exec->addParam('--pdf-xmp=' . $path);
		}
		elseif (self::$command === 'weasyprint') {
			$this->exec->addParam('--xmp-metadata=' . $path);
		}
		else {
			return false;
		}

		return true;
	}

	public function attachAsData(string $path): bool
	{
		if (self::$command === 'prince') {
			$this->exec->addParam('--attach-data=' . $path);
		}
		// see https://github.com/Kozea/WeasyPrint/pull/2658
		elseif (self::$command === 'weasyprint') {
			$this->exec->addParam('--attachment=' . $path);
			$this->exec->addParam('--attachment-relationship=Data');
		}
		else {
			return false;
		}

		return true;
	}
	/**
	 * Filter HTML code for use with PDF transformation software
	 */
	protected function filterHTML(string $str): string
	{
		// Some security things.
		// This is probably not 100% perfect but will avoid most possible attacks, and might alert us.
		// Using a proxy is better, see config.dist.php for details

		// Remove <base href="..."> tags to avoid relative URIs
		$str = preg_replace('/<base[^>]*href[^>]*>/i', '', $str);

		// Remove any javascript
		$str = preg_replace('/<script.*?<\/script[^>]*>/si', '', $str);

		// Remove any CSS @import rules
		// @import http://evil.com/style.css;
		// @import url('http://evil.com/style.css');
		$str = preg_replace('/@import.*(?:;|$);/ims', '', $str);

		// Remove meta tags: content="0; url=http://evil.com/"
		$str = preg_replace('!<meta[^>]*url\s*=[^>]*>!i', '', $str);

		$url_filter = function (array $match): string {
			$url = trim(html_entity_decode(trim($match[2] ?? $match[1], '\'"')));

			if (0 === strpos($url, 'http')) {
				return $match[0];
			}

			if (0 === strpos($url, 'https://paheko.cloud/')) {
				return $match[0];
			}

			if (0 === strpos($url, 'data:')) {
				return $match[0];
			}

			if (Utils::isLocalURL($url)) {
				return $match[0];
			}

			ErrorManager::reportExceptionSilent(new \LogicException('XSS attempt in CSS used in PDF: ' . $match[0]));
			return '';
		};

		// Restrict external URLs in CSS
		$str = preg_replace_callback('!url\s*\((.+?)\)!im', $url_filter, $str);

		// Restrict external URLs in HTML tags
		$str = preg_replace_callback('!(?:src|data)\s*=\s*([\'"`])((?:[a-z0-9]+:|//).+?)\1!im', $url_filter, $str);

		$str = self::appendCookieToURLs($str);
		$str = preg_replace('!(<html.*?)class="!s', '$1class="pdf ', $str);

		return $str;
	}

	static public function appendCookieToURLs(string $str): string
	{
		$cookie = Session::getCookie();
		$secret = Session::getCookieSecret();

		if (!$cookie) {
			return $str;
		}

		// Append session cookie to URLs, so that <img> tags and others work
		$r = preg_quote(WWW_URL, '!');
		$r = '!(\bsrc=|<link[^>]+href=)(["\'])((?:/|' . $r . ').*?)(\\2)!';

		$str = preg_replace_callback($r, function ($match) use ($cookie, $secret): string {
			$url = $match[3];

			if (false !== strpos($url, '?')) {
				$separator = '&amp;';
			}
			else {
				$separator = '?';
			}

			if (substr($url, 0, 1) === '/') {
				$url = BASE_URL . ltrim($url, '/');
			}

			return $match[1] . $match[2] . $url . $separator . $cookie . htmlspecialchars($secret) . $match[2];
		}, $str);

		return $str;
	}

	/**
	 * Displays a PDF from a string
	 */
	public function stream(): void
	{
		// If there is no program found, try to see if there's a plugin
		if (!self::$command
			&& Plugins::hasSignal('pdf.stream')) {
			$in = ['string' => $this->html];

			$signal = Plugins::fire('pdf.stream', true, $in);

			if ($signal && $signal->isStopped()) {
				return;
			}

			unset($signal, $in);
		}

		$this->render(false);
	}

	public function output(): string
	{
		return $this->render(true);
	}

	protected function render(bool $return): ?string
	{
		// Only Prince and WeasyPrint can handle using STDIN and STDOUT and stream PDF
		// For others, store PDF in temporary file
		if (!in_array(self::$command, self::STREAM_SUPPORTED, true)) {
			$file = $this->save();

			if ($return) {
				return file_get_contents($file);
			}
			else {
				readfile($file);
			}

			unlink($file);
			return null;
		}

		$exec = clone $this->exec;

		if (self::$command === 'prince') {
			// Prince is fast, right? Fingers crossed
			$timeout = 10;
			$params = ['-o', '-', '-'];
		}
		elseif (self::$command === 'weasyprint') {
			$timeout = 30;
			$params = ['-', '-'];
		}
		else {
			throw new \LogicException('Unsupported stream PDF command: ' . self::$command);
		}

		$exec->addParams($params);
		$exec->setStdin($this->html);

		if (!$return) {
			$exec->togglePrintStdout(true);
		}

		$code = $exec->run();

		if ($code) {
			throw new \RuntimeException(sprintf('PDF command "%s" failed with code %d: %s', $exec->getCommand(), $code, $exec->getStdout() . $exec->getStderr()));
		}
		if (PDF_USAGE_LOG) {
			file_put_contents(PDF_USAGE_LOG, date("Y-m-d H:i:s\n"), FILE_APPEND);
		}

		if ($return) {
			return $exec->getStdout();
		}

		return null;
	}

	/**
	 * Creates a PDF file, returns the file path
	 * @return string File path of the PDF file (temporary file), you MUST delete or move it
	 */
	public function save(): ?string
	{
		// We can't use tempnam or Static_Cache as the file MUST have a .html extension
		// for some PDF renderers to work correctly
		$source = sprintf('%s/print-%s.html', CACHE_ROOT, bin2hex(random_bytes(16)));
		$target = str_replace('.html', '.pdf', $source);

		Utils::safe_mkdir(CACHE_ROOT, null, true);
		file_put_contents($source, $this->html);

		// Try to see if there's a plugin first, if PDF_COMMAND is auto
		if (!self::$command
			&& Plugins::hasSignal('pdf.create')) {
			$in = ['source' => $source, 'target' => $target];

			$signal = Plugins::fire('pdf.create', true, $in);

			if ($signal && $signal->isStopped()) {
				Utils::safe_unlink($source);
				return $target;
			}

			unset($in, $signal);
		}

		$exec = clone $this->exec;
		$params = [];

		if (self::$command === 'prince') {
			$timeout = 10;
			$params = ['-o', $target, $source];
		}
		elseif (self::$command === 'chromium') {
			$timeout = 30;
			$params = ['--print-to-pdf=' . $target, $source];
		}
		elseif (self::$command === 'weasyprint') {
			$timeout = 30;
			$params = [$source, $target];
		}

		try {
			$exec->addParams($params);
			$exec->run();
		}
		finally {
			Utils::safe_unlink($source);
		}

		if (!file_exists($target)) {
			throw new \RuntimeException(sprintf('PDF command "%s" failed: %s', $exec->getCommand(), $exec->getStdout() . $exec->getStderr()));
		}

		if (PDF_USAGE_LOG) {
			file_put_contents(PDF_USAGE_LOG, date("Y-m-d H:i:s\n"), FILE_APPEND);
		}

		return $target;
	}
}
