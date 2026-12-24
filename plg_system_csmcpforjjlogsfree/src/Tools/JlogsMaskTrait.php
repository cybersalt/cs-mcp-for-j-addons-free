<?php
/**
 * @package     MCP for JLogs
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjjlogsfree\Tools;

\defined('_JEXEC') or die;

/**
 * Hides passwords, keys and tokens in log text, and personal data unless it was asked for.
 *
 * It knows the usual shapes: a name such as password or api_key with a value behind it,
 * well-known kinds of keys, sign-ins in addresses, headers, mail commands and on a command
 * line, arguments in stack traces. In doubt it hides. Text that can't be checked is not shown.
 */
trait JlogsMaskTrait
{
	/** What stands in front of a secret. After the first group a value can hold anything; after the second it is one word, or more behind a colon and a space. */
	private const NAMES_LONG = 'passw(?:or)?d|pass_wd|passwort|passphrase|passcode|passwrd|passwd|pwd|pswd|(?<![a-z])(?:psw|pw|mdp|clave|senha|heslo|has[lł]o|parola)(?![a-z])|(?<!by)(?<!com)(?<!tres)pass(?![a-z])|contrase(?:ñ|n)a|wachtwoord|mot_de_passe|kennwort|adgangskode|l(?:ö|o)senord|пароль|auth[_\-]?pw|cookie|authorization';
	private const NAMES_WORD = 'secret|token|api[_.\- ]?key|(?:access|private|public|secret|signing|encryption|licen[cs]e|download|merchant|account|client|webhook|auth|site|service|storage|app|application|master|shared|deploy)[_.\- ]?key|download[_.\- ]?id|dlid|credential|signature|session[_.\- ]?id|session[_.\- ]?key|sessid|phpsessid|nonce|\b(?:auth|bearer)(?![a-z])|(?<![a-z])(?:otp|cvv|cvc|iban|pin|jwt|sid|salt|sig)(?![a-z])|(?:verification|recovery|security|auth(?:orization|entication)?|activation|reset|backup|one[_\- ]time|[2m]fa)[_.\- ]?code';

	/** The same for persons: a full name, a number, and one word that more words with a capital can follow. */
	private const NAMES_PERSON = '(?:user|first|last|full|sur|given|family|display|nick)[_.\- ]?name';
	private const NAMES_PHONE  = 'phone|mobile|(?<![a-z])(?:tel|fax)(?![a-z])';
	private const NAMES_USER   = 'user(?![_.\- ]?(?:id|ids|agent|group|groups|name|s)(?![a-z]))|login';

	/** Between a name and its value: quotes, brackets and what print_r() and var_dump() add; then = or : or => and the like, also of SQL; or the form of serialize(). */
	private const BETWEEN = '(?:(?:\\\\*["\'`]|%(?:25)?2[27]|&quot;|&#0?3[49];|%(?:25)?5B[\w\-]{0,40}%(?:25)?5D|%(?:25)?5D|\[[\w\-*]{0,40}\]|\]|:protected|:[\w\\\\]{1,100}:private|:\\\\*"[\w\\\\]{1,100}\\\\*":private){0,6}(?:\s(?:is|was|provided|given|supplied|entered|generated)(?=:))?\s{0,40}(?:=>|:=|={1,3}|!=|<>|(?:not\s{1,9})?r?like(?=\s{1,9}\\\\*["\'])|:(?!:)|→|(?<=\s)->(?=\s)|：|﹕|%(?:25)?3D|%(?:25)?3A)(?:[ \t]{0,40}[|>][+\-]?[ \t]{0,40}\n[ \t]{1,40}|\s{0,60}(?:string\(\d+\)\s{0,4})?)|\\\\*"?;s:\d{1,6}:)';

	private const QUOTE = '(?:\\\\*["\']|&quot;)';

	/** Values that say something about a secret without being one. */
	private const HARMLESS = '/^(?:true|false|null|nil|yes|no|none|array|object|0|1|\*+|-+|and|(?:(?:the|this) )?(?:(?:field|value|password|token|key) )?(?:(?:is|was) )?(?:not )?(?:empty|missing|required|invalid|incorrect|wrong|expired|set|valid|correct|too short|too long)(?: at [\d\-T:+ ]+Z?)?(?: \(min(?:imum)?\.? \d+\))?\.?|not|is)$/i';

	/** How a sentence about a secret starts. */
	private const STATUS = '/^(?:could not|cannot|can\'t|failed to|unable to|does not|did not|must (?:be|not|have)|has (?:been|expired|no)|is (?:not|missing|required|invalid|empty|too)|was not) (?=\S)/i';

	/** Words that make another thing of the name in front of them: PasswordReset, cookieconsent. */
	private const THINGS = '/(?:passwor[dt]|token|secret|cookie|session|auth|signature|credential|nonce)s?[_\-]?(?:consent|banner|reset|service|manager|handler|helper|controller|model|view|plugin|module|provider|factory|storage|store|repository|listener|subscriber|middleware|guard|policy|validator|generator|checker|notice|bar|popup|law)s?\z/i';

	/** An extension that is named after what it does; password, secret and key are not among them. */
	private const EXTENSIONS = '/^(?:plg|com|mod|tpl|lib|pkg)_[\w\-]*(?:cookie|token|auth|login|session|user)s?\z/i';

	/** A word with letters and digits, as keys and passwords have. */
	private const MIXED = '/(?<![\w\/.\-])(?=[\w+\/=\-]*\d)(?=[\w+\/=\-]*[A-Za-z])[\w+\/=\-]{7,}/';

	private const KEYS = '/(?<![A-Za-z0-9])(?:sk|rk|pk)[-_](?:live|test|ant|proj|or)?[-_]?[A-Za-z0-9_\-]{8,}|(?<![A-Za-z0-9])whsec_[A-Za-z0-9+\/=]+|(?<![A-Za-z0-9])gh[pousr]_[A-Za-z0-9]+|github_pat_\w+|glpat-[\w\-]+|xox[a-z]-[\w\-]+|(?<![A-Za-z0-9])A[KS]IA[A-Z0-9]{12,}|AIza[\w\-]{10,}|ya29\.[\w\-.]+|(?<![A-Za-z0-9])1\/\/0[\w\-]{8,}|(?<![A-Za-z0-9])SG\.[\w\-]+\.[\w\-]+|eyJ[\w\-]{5,}(?:\.[\w\-]*){0,2}|\$argon2\w*\$[^\s\"\';<>)]+|\$(?:2[abxy]|P|H|1|5|6)\$[^\s"\',;<>)]+|(?<![A-Za-z0-9])EAA[A-Za-z0-9]{20,}'
		. '|(?<=hooks\.slack\.com)(?:\\\\*\/[\w\-]+){2,}|(?<!\d)\d{6,12}:[A-Za-z0-9_\-]{25,}|GOCSPX-[\w\-]+|(?<![A-Za-z0-9\-])key-[a-z0-9]{20,}|xkeysib-[\w\-]+|(?<![A-Za-z0-9])sess_[A-Za-z0-9,\-]{8,}|(?<![A-Za-z0-9])(?:shp(?:at|ss|ca|pa)|npm|dop_v1)_[A-Za-z0-9]{20,}|(?<![A-Za-z0-9])sq0[a-z]{3}-[\w\-]{20,}|(?<![A-Za-z0-9])(?:SK|AC)[0-9a-f]{32}(?::\w+)?/';

	private const UNCHECKED = '[This entry can\'t be checked for passwords, so it is not shown.]';

	private function jlMask(string $text, bool $personal): string
	{
		try {
			$text = mb_scrub($text, 'UTF-8');
			// Invisible characters could split a word such as password, or carry hidden text.
			$text = $this->jlSwap('/[\x00-\x08\x0B-\x1F\x7F\x{80}-\x{9F}]|\p{Cf}/u', '', $text);
			// Spaces that only look like the usual one.
			$text = $this->jlSwap('/[\x{A0}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}]/u', ' ', $text);
			$text = $this->jlWithoutSitePath($text);
			$text = $this->jlSwap('/-----BEGIN [A-Z0-9 ]*PRIVATE KEY(?: BLOCK)?-----.*?(?:-----END [A-Z0-9 ]*-----|\z)/s', static fn ($m) => self::jlSameLines($m[0], '[hidden key]'), $text);
			$text = $this->jlHideRows($text, self::NAMES_LONG . '|' . self::NAMES_WORD, '[hidden]');
			$text = $this->jlHideArguments($text);
			$text = $this->jlHideSignIns($text);
			if ($this->jlMatches('/' . self::NAMES_LONG . '|' . self::NAMES_WORD . '/iu', $text)) {
				$text = $this->jlHidePairs($text);
				$text = $this->jlHideValues($text, self::NAMES_LONG, '[hidden]', 'long');
				$text = $this->jlHideValues($text, self::NAMES_WORD, '[hidden]', 'word');
			}
			$text = $this->jlHideRest($text);
			$text = $this->jlSwap('/((?:[a-z][a-z0-9+.\-]{1,20}):(?:\\\\*\/){2})[^\s\/@"\'<>:]{0,200}:[^\s"\'<>\/]{0,200}@/i', '$1[hidden]@', $text);
			// A key as the only sign-in, and a password with a slash; example.com:8080/a@b is neither.
			$text = $this->jlSwap('/(:(?:\\\\*\/){2})(?=[^\s\/@"\'<>:]*\d)(?=[^\s\/@"\'<>:]*[a-z])[^\s\/@"\'<>:\[]{8,200}@/i', '$1[hidden]@', $text);
			$text = $this->jlSwap('/(:(?:\\\\*\/){2})[^\s\/@"\'<>:\[]{0,200}:(?!\d{1,5}(?:[\/?#]|\z))[^\s"\'<>@]{1,200}@/i', '$1[hidden]@', $text);
			$text = $this->jlSwap(self::KEYS, '[hidden key]', $text);
			$text = $this->jlSwap('/^[ \t]*(?=[^\n]*\d)(?=[^\n]*[A-Z])[A-Za-z0-9+\/]{60,}={0,2}[ \t]*$/m', '[hidden key]', $text);
			$text = $this->jlSwap('/(?<![A-Za-z0-9])(?:[a-f0-9]{32,}|[A-F0-9]{32,}|(?=[A-Za-z_\-]*\d[A-Za-z_\-]*\d[A-Za-z_\-]*\d)(?=[A-Z0-9_\-]*[a-z])(?=[a-z0-9_\-]*[A-Z])[A-Za-z0-9_\-]{40,})(?![A-Za-z0-9])/', '[hidden key]', $text);
			$text = $this->jlSwap('/(?<![\d.])(?:3[47]|[45]\d|6\d|2[2-7])\d{2}(?:[ -]?\d{2,6}){2,4}(?![\d.])/', static fn ($m) => self::jlIsCard($m[0]) ? '[hidden card number]' : $m[0], $text);

			return $personal ? $text : $this->jlHidePeople($text);
		} catch (\OverflowException) {
			return self::UNCHECKED;
		}
	}

	private function jlHidePeople(string $text): string
	{
		$text = $this->jlSwap('/[\w.+\-]{1,100}(?:@|%(?:25)?40|&#64;|\\\\u0040)[\w\-]{1,100}(?:\.[\w\-]{1,60})+/u', '[email]', $text);
		$text = $this->jlSwap('/(?<![\d.])(?!127\.0\.0\.1(?!\d))(?!0\.0\.0\.0(?!\d))(?:(?:25[0-5]|2[0-4]\d|1?\d?\d)\.){3}(?:25[0-5]|2[0-4]\d|1?\d?\d)(?!\.?\d)/', '[ip]', $text);
		$text = $this->jlSwap('/(?<![\w:.])[0-9a-f]{0,4}(?::[0-9a-f]{0,4}){2,8}(?!\w)/i', static function ($m) {
			$ip   = strlen($m[0]) > 2 && str_ends_with($m[0], ':') && !str_ends_with($m[0], '::') ? substr($m[0], 0, -1) : $m[0];
			// Feed::add is a class with a method, though it could be an address too.
			$real = $ip !== '::1' && preg_match('/\d|:.*:.*:/', $ip) && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;

			return $real ? '[ip]' . substr($m[0], strlen($ip)) : $m[0];
		}, $text);
		$text = $this->jlSwap('/\b(user\s+)(["\'`])(?:(?!\2)[^\n])*\2/iu', '$1$2[name]$2', $text);
		if (!$this->jlMatches('/name|user|login|phone|mobile|tel|fax/i', $text)) {
			return $text;
		}
		$text = $this->jlSwap('/(<[\w:.\-]{0,60}(?:' . self::NAMES_PERSON . '|' . self::NAMES_PHONE . ')[\w:.\-]{0,60}(?:\s[^<>]{0,300})?>)([^<\[][^<]*)/iu', static fn ($m) => $m[1] . self::jlSameLines($m[2], '[name]'), $text);
		$text = $this->jlHideRows($text, self::NAMES_PERSON . '|' . self::NAMES_PHONE . '|' . self::NAMES_USER, '[name]');
		$text = $this->jlHideValues($text, self::NAMES_PERSON, '[name]', 'person');
		$text = $this->jlHideValues($text, self::NAMES_PHONE, '[phone]', 'phone');

		return $this->jlHideValues($text, self::NAMES_USER, '[name]', 'user');
	}

	/** Is this an address the tools hide? */
	protected function jlIsPersonal(string $text): bool
	{
		return $this->jlHidePeople($text) !== $text;
	}

	/** The arguments in a stack trace, and of functions to sign in. */
	private function jlHideArguments(string $text): string
	{
		if (!str_contains($text, '(')) {
			return $text;
		}
		$text = $this->jlHideSteps($text);
		$text = $this->jlSwap('/(\b(?:\w{0,40}(?:login|logon|signin|authenticate|password)\w{0,40}|mysqli?(?:_p|_real_)?(?:_?connect)?|(?:mysqli|pdo)::__construct|pdo|ldap_bind|imap_open|aes_(?:en|de)crypt)\()(?=[^\n)]{0,2000}["\'])[^\n]{0,2000}?(\)(?![\w"\',]))/i', '$1[hidden]$2', $text);

		// The two forms without a line number behind the file.
		return $this->jlSwap('/(?<!\S)((?:#\d+\s+|PHP\s+\d+\.\s+)(?!(?:require|include)(?:_once)?\()[\w\\\\:>{}\-]{1,300}\()[^\n]{1,2000}?(\)\s+(?:called at \[|\S{1,300}:\d+))/', '$1[hidden]$2', $text);
	}

	/** Steps such as #1 /x/file.php(12): Foo->bar('text'). On one line they have a \n as text between them. */
	private function jlHideSteps(string $text): string
	{
		$found = preg_match_all('/#\d+ (?:[^\n]{0,1000}?\(\d+\)|\[internal function\]): (?![^\n(]*(?:require|include)(?:_once)?\()[^\n(]{1,300}\(/', $text, $hits, PREG_OFFSET_CAPTURE);
		if ($found === false) {
			throw new \OverflowException();
		}
		$out  = '';
		$done = $stop = $quote = 0;
		foreach ($hits[0] as [$head, $offset]) {
			$from = $offset + strlen($head);
			if ($offset < $done) {
				continue;
			}
			if ($from >= $stop) {
				$stop = preg_match('/\n|\\\\n#\d/', $text, $m, PREG_OFFSET_CAPTURE, $from) ? $m[0][1] : strlen($text);
			}
			if ($quote < $from) {
				$quote = $from + strcspn($text, '"\'', $from);
			}
			// Without a quote there is no text among the arguments.
			if ($quote >= $stop) {
				continue;
			}
			$end = $stop;
			if (preg_match('/\)(?=\s*(?:#\d+ |\\\\n|\z))/', substr($text, $quote, $stop - $quote), $m, PREG_OFFSET_CAPTURE)) {
				$end = $quote + $m[0][1];
			} elseif (preg_match('/\G(?:\n(?!#\d)[^\n]*){1,5}?(?=\)[ \t]*(?:\n|\z))/', $text, $m, 0, $stop)) {
				// An argument with a line break in it.
				$end = $stop + strlen($m[0]);
			} elseif (substr_count($text, "'", $from, $stop - $from) % 2 === 1 && preg_match('/\G(?:\n(?!#\d)[^\n]*){1,5}?\'(?=\)(?!["\',]))/', $text, $m, 0, $stop)) {
				// The same with more text behind the last bracket.
				$end = $stop + strlen($m[0]);
			}
			$out .= substr($text, $done, $from - $done) . self::jlSameLines(substr($text, $from, $end - $from), '[hidden]');
			$done = $end;
		}

		return $out . substr($text, $done);
	}

	/**
	 * Values that stand apart from their names in SQL: the rows behind INSERT INTO x (names) VALUES,
	 * when one of the names is meant, and the list behind name IN. All of them go, as it takes
	 * counting to tell which is which, and a quote in a text can throw that off.
	 */
	private function jlHideRows(string $text, string $names, string $mark): string
	{
		$found = preg_match_all('/\b(?:INSERT|REPLACE)\s[^()]{1,300}+\(([^()]{1,20000}+)\)(?:\s|\\\\[nrt])*VALUES?(?:\s|\\\\[nrt])*(?=\()'
			. '|(?<![\w.\-])[\w.\-]{0,60}?(?:' . $names . ')[\w.\-]{0,60}+\\\\*["\'`]?\s{1,40}(?:NOT\s{1,9})?IN\s{0,9}(?=\(\s{0,9}\\\\*["\'])/iu', $text, $hits, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
		if ($found === false) {
			throw new \OverflowException();
		}
		$out  = '';
		$done = 0;
		foreach ($hits as $hit) {
			$from = $hit[0][1] + strlen($hit[0][0]);
			if ($hit[0][1] < $done || (isset($hit[1]) && !$this->jlMatches('/' . $names . '/iu', $hit[1][0]))) {
				continue;
			}
			$end  = $this->jlRowsEnd($text, $from);
			$rows = substr($text, $from, $end - $from);
			// Only the signs for values that come later.
			if (preg_match('/\A(?:[\s(),?]|:\w{1,60}|\bNULL\b|\bDEFAULT\b|\bNOW\(\)|\[hidden\]|\[name\])*+\z/i', $rows)) {
				continue;
			}
			// The brackets stay, so that a call in a trace around it still ends where it did.
			$inner = str_ends_with($rows, ')') ? 1 : 0;
			$out  .= substr($text, $done, $from - $done) . '(' . self::jlSameLines(substr($rows, 1, strlen($rows) - 1 - $inner), $mark) . ($inner ? ')' : '');
			$done  = $end;
		}

		return $out . substr($text, $done);
	}

	/** Where the rows end that start with the bracket at $at: (1, 'a'), (2, 'b'). In doubt at the end of the text. */
	private function jlRowsEnd(string $text, int $at): int
	{
		$size = strlen($text);
		$deep = 0;
		$used = '';
		while (($at += strcspn($text, '\'"()', $at)) < $size) {
			$sign = $text[$at];
			if ($sign === '(') {
				$deep++;
			} elseif ($sign === ')' && --$deep === 0) {
				if (preg_match('/\G\)(?:\s|\\\\[nrt])*,(?:\s|\\\\[nrt])*(?=\()/', $text, $m, 0, $at)) {
					$at += strlen($m[0]);
					continue;
				}
				// One more end of a text on this line: a quote in a value was taken for its end.
				return $used !== '' && preg_match('/\G[^\n]*' . $used . '\s*[,)]/', $text, $m, 0, $at + 1) ? $size : $at + 1;
			} elseif ($sign !== '(' && $sign !== ')') {
				$used    = $used === '' ? $sign : $used;
				$slashes = $this->jlSlashesAt($text, $at);
				while (true) {
					$at = strpos($text, $sign, $at + 1);
					if ($at === false) {
						return $size;
					}
					$n = $this->jlSlashesAt($text, $at);
					if ($n !== $slashes && ($slashes > 0 || $n % 2 === 1)) {
						continue;
					}
					if ($slashes > 0 || ($text[$at + 1] ?? '') !== $sign) {
						break;
					}
					$at++;
				}
			}
			$at++;
		}

		return $size;
	}

	/** How many backslashes stand in front of $at. */
	private function jlSlashesAt(string $text, int $at): int
	{
		for ($n = 0; $n < $at && $text[$at - $n - 1] === '\\'; $n++);

		return $n;
	}

	/** Sign-ins as they stand in headers, mail and FTP commands, SQL and on a command line. */
	private function jlHideSignIns(string $text): string
	{
		$text = $this->jlSwap('/\b(Bearer)([\s:=]{1,20}["\']?)(?!\[hidden)(?!(?:token|authentication|authorization|scheme|realm|header|error)\b)[A-Za-z0-9._~+\/=\-]{6,}/i', '$1$2[hidden]', $text);
		// "Basic settings" is no sign-in: one plain word behind these stays.
		$text = $this->jlSwap('/\b((?i:Basic|Digest))(\s+["\']?)(?!\[hidden)(?!(?:[A-Za-z][a-z]+|[A-Z]+)(?![\w=+\/.\-]))[A-Za-z0-9._~+\/=\-]{6,}/', '$1$2[hidden]', $text);
		$text = $this->jlSwap('/\b(AUTH(?:ENTICATE)?[ \t]+(?:PLAIN|LOGIN|CRAM-MD5|DIGEST-MD5|NTLM|XOAUTH2?|OAUTHBEARER)[ \t]+)[^\s"\']+/', '$1[hidden]', $text);
		$text = $this->jlSwap('/(CLIENT -> SERVER:[ \t]*)(?!STARTTLS\b)[A-Za-z0-9+\/]{8,}={0,2}(?=[ \t]*(?:\n|\z|<br))/', '$1[hidden]', $text);
		// The older form of the same, with = at the end; and what follows on the question for the password.
		$text = $this->jlSwap('/(SMTP ->[ \t]*)[A-Za-z0-9+\/]{4,}={1,2}(?=[ \t]*(?:\n|\z|<br))/', '$1[hidden]', $text);
		$text = $this->jlSwap('/(\b334[ \-]UGFzc3dvcmQ6[ \t]*\n(?:[^\n:]{0,40}:[ \t]*)?)[A-Za-z0-9+\/]+={0,2}/', '$1[hidden]', $text);
		$text = $this->jlSwap('/(\bPrivate-Lines:[ \t]*\d+[ \t]*\n)((?:[A-Za-z0-9+\/=]++(?:\n|\z))++)/', static fn ($m) => $m[1] . self::jlSameLines(rtrim($m[2], "\n"), '[hidden key]') . (str_ends_with($m[2], "\n") ? "\n" : ''), $text);
		$text = $this->jlSwap('/(?<![\w\-])(PASS[ \t]+)(?![=:]|\[hidden)[^\s"\']+/', '$1[hidden]', $text);
		$text = $this->jlSwap('/(?<![\w\-])(LOGIN[ \t]+(?:"[^"\n]*"|(?!(?i:plain|failed|failure|attempt|error|successful|from|for|ok|as|by|with|to|page|form|is|was|not|at|on|in)\b)[^\s"\']+)[ \t]+)(?:"[^"\n]*"|[^\s"\'\[][^\s"\']*)/', '$1[hidden]', $text);
		$text = $this->jlSwap('/\b(IDENTIFIED\s+(?:WITH\s+\S+\s+)?(?:BY|AS)\s+(?:PASSWORD\s+)?)(\\\\*["\'])(?:(?!\2)[^\n])*(?:\2|(?=\n|\z))/i', '$1$2[hidden]$2', $text);
		$text = $this->jlSwap('/((?<![\w\-])--[\w\-]{0,40}?(?:pass(?:word|wd|phrase)?|pwd|secret|token|key)(?:[ \t]+|=))(?!-|\[hidden)(?:(["\'])(?:(?!\2)[^\n])*\2?|[^\s"\']+)/i', '$1[hidden]', $text);
		$text = $this->jlSwap('/(\b(?:mysql|mariadb)\w*\b[^\n]{0,300}?\s-p)[^\s]+/', '$1[hidden]', $text);

		$text = $this->jlSwap('/((?<![\w\-.\/])(?:sshpass\s{1,9}-p|redis-cli\b[^\n]{0,300}?\s-a|zip\b[^\n]{0,300}?\s-P|openssl\s[^\n]{0,300}?\s-[kK])[ \t]{0,9})(?:(["\'])(?:(?!\2)[^\n])*\2?|(?!-)[^\s"\']+)/', '$1[hidden]', $text);
		$text = $this->jlSwap('/(\bcurl\b[^\n]{0,300}?\s-u["\']?[^\s:"\'\-][^\s:"\']*:)[^\s"\']+/', '$1[hidden]', $text);

		return $this->jlSwap('/(\s(?:-u|--user)[ \t]+["\']?[^\s:"\']+:)[^\s"\']+/', '$1[hidden]', $text);
	}

	/** Name and value apart from each other: elements of XML and HTML, and lists such as {"name": "password", "value": "x"}. */
	private function jlHidePairs(string $text): string
	{
		$name = '[\w:.\-\[\]]{0,60}(?:' . self::NAMES_LONG . '|' . self::NAMES_WORD . ')[\w:.\-\[\]]{0,60}';
		$hide = static fn ($m) => $m[1] . self::jlSameLines($m[2], '[hidden]');
		if (str_contains($text, '&lt;')) {
			$text = $this->jlSwap('/(&lt;(?!\/)' . $name . '(?:\s(?:(?!&gt;)[^\n]){0,300})?(?<!\/)&gt;)((?:(?!&lt;)[^\n])+)/iu', $hide, $text);
		}
		if (str_contains($text, '<')) {
			$text = $this->jlSwap('/(<' . $name . '(?:\s[^<>]{0,300})?(?<!\/)>\s*)(<!\[CDATA\[.*?(?:\]\]>|\z)|[^<\s][^<]*)/isu', $hide, $text);
			$text = $this->jlSwap('/(<\w[\w:.\-]*\s(?:[^<>]{0,300}\s)?(?:name|key|id|type)\s*=\s*["\']?' . $name . '["\']?(?:\s[^<>]{0,300})?(?<!\/)>\s*)(<!\[CDATA\[.*?(?:\]\]>|\z)|[^<\s][^<]*)/isu', $hide, $text);
			$text = $this->jlSwap('/(<name>\s*' . $name . '\s*<\/name>\s*<value>\s*(?:<\w+>)?)([^<]+)/iu', $hide, $text);
			// Attributes of one element, in any order.
			$text = $this->jlSwap('/<\w[\w:.\-]*(?:\s+[\w:.\-]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'<>]+))?)++/u', function ($m) use ($name) {
				return $this->jlMatches('/\s(?:name|key|id|type)\s*=\s*["\']?' . $name . '(?:["\'\s]|\z)|\A<' . $name . '\s/iu', $m[0])
					? $this->jlSwap('/(\s(?:value|content|default)\s*=\s*)("[^"]*"|\'[^\']*\'|[^\s"\'<>]+)/i', static fn ($v) => $v[1] . '"' . self::jlSameLines($v[2], '[hidden]') . '"', $m[0]) : $m[0];
			}, $text);
		}
		$q    = self::QUOTE;
		$key  = $q . '(?:name|key|field|id|label)' . $q . '\s*(?::|=>)\s*' . $q . $name . $q;
		$more = '(?:' . $q . '\w{1,40}' . $q . '\s*(?::|=>)\s*(?:' . $q . '[^"\'\\\\&\n]{0,100}' . $q . '|[\w.\-]{1,40})\s*,\s*){0,5}';
		$text = $this->jlSwap('/(' . $key . '\s*,\s*' . $more . $q . '(?:value|val|contents?|data)' . $q . '\s*(?::|=>)\s*)(' . $q . ')(?:(?!\2)[^\n])*/iu', '$1$2[hidden]', $text);
		$text = $this->jlSwap('/(\bdefine\s{0,9}\(\s{0,9}' . $q . $name . $q . '\s{0,9},\s{0,9})(' . $q . ')(?:(?!\2)[^\n])*/iu', '$1$2[hidden]', $text);

		return $this->jlSwap('/(' . $q . '(?:value|val|contents?|data)' . $q . '\s*(?::|=>)\s*)(' . $q . ')(?:(?!\2)[^\n])*+(\2\s*,\s*' . $key . ')/iu', '$1$2[hidden]$3', $text);
	}

	/** What the rules with = and : leave: a quoted text or a key-like word near a name, and parts of an address. */
	private function jlHideRest(string $text): string
	{
		$name  = '(?:passw(?:or)?d|passwort|passwd|passphrase|pwd|(?<!unexpected )token|secret|credentials?|(?:api|licen[cs]e|update|download|access|private|encryption|activation)[_\- ]?key|(?:activation|verification|security|recovery) code|(?<![a-z])otp|authorization)';
		$mixed = '(?-i:(?![\/\\\\]|[A-Za-z]:[\/\\\\]|\S+\.(?:php|js|css|xml|log|html?)\b)(?=[^\s"\'<>]*\d)(?=[^\s"\'<>]*[a-z])(?=[^\s"\'<>]*[A-Z])[^\s"\'<>()\[\]]{7,})';
		if ($this->jlMatches('/' . $name . '/i', $text)) {
			$text = $this->jlSwap('/(?<![\w$"\'.\-])([\w.\-]{0,60}?' . $name . '[ \t]{1,4})(["\'`])(?=[^\s"\'`,;)])(?:(?!\2)[^\n])*\2/iu', '$1$2[hidden]$2', $text);
			$text = $this->jlSwap('/(?<![\w$"\'.\-])([\w.\-]{0,60}?' . $name . '[ \t]{1,4}(?:is|was)[ \t]{1,4})(["\'`])(?=[^\s"\'`,;)])((?:(?!\2)[^\n])*)\2/iu', static fn ($m) => preg_match(self::HARMLESS, $m[3]) ? $m[0] : $m[1] . $m[2] . '[hidden]' . $m[2], $text);
			$text = $this->jlSwap('/(?<![\w$])([\w.\-]{0,60}?' . $name . '["\']?(?:[ \t]{1,20}(?:(?:(?:was|is|has been)[ \t]+)?(?:re)?(?:set|changed)[ \t]+(?:from[ \t]+[^\s:]{1,60}[ \t]+)?to[ \t]+|(?:is|was|for|of|ist|to)[ \t]+(?:[^\s:]{1,60}:?[ \t]+)??)?|[ \t]?[:,;|~]{1,2}[ \t]?)[("\'\[]{0,2})' . $mixed . '/iu', '$1[hidden]', $text);
		}
		$text = $this->jlSwap('/(?<![\w$])((?:session|key|hash|code|auth)["\']?\s?(?:=>?|:)\s?["\']?)' . $mixed . '/i', '$1[hidden]', $text);

		return $this->jlSwap('/([?&;](?:amp;)?(?:key|code|sig|hmac|hash|k|state)=)([^&\s"\'<>#;\[]{4,})/i', static fn ($m) => (preg_match('/\d/', $m[2]) && preg_match('/[A-Za-z]/', $m[2])) || strlen($m[2]) >= (preg_match('/(?:key|code)=\z/i', $m[1]) ? 8 : 20) ? $m[1] . '[hidden]' : $m[0], $text);
	}

	/**
	 * Replace the value behind each of these names.
	 *
	 * long: it can hold spaces, so without quotes it goes on to the next sign that ends it.
	 * word: one word, or as long when there is a space behind the colon.
	 * person: to the next sign or the next name. phone: digits and what stands between them.
	 * user: one word, and the words with a capital behind it.
	 */
	private function jlHideValues(string $text, string $names, string $mark, string $kind): string
	{
		$found = preg_match_all('/(?<![\w.\-])([\w.\-]{0,60}?(?:' . $names . ')[\w.\-]{0,60}+)' . self::BETWEEN . '/iu', $text, $hits, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
		if ($found === false) {
			throw new \OverflowException();
		}
		$out  = '';
		$done = 0;
		foreach ($hits as [[$all, $offset], [$name]]) {
			$from = $offset + strlen($all);
			if ($offset < $done || $from >= strlen($text)) {
				continue;
			}
			$header        = $kind === 'long' && preg_match('/cookie|authorization/i', $name) === 1;
			[$start, $end] = $this->jlValue($text, $from, $kind === 'word' && ctype_space($all[-1]) ? 'words' : $kind, $header);
			$value         = trim(substr($text, $start, $end - $start));
			if ($value === '' || preg_match('/\A\[(?:hidden(?: key| card number)?|name|phone|email|ip)\]\z/', $value) || preg_match(self::HARMLESS, $value) || $this->jlIsSentence($name, substr($all, strlen($name)), $value, $header)) {
				continue;
			}
			$out .= substr($text, $done, $start - $done) . self::jlSameLines(substr($text, $start, $end - $start), $mark);
			$done = $end;
		}

		return $out . substr($text, $done);
	}

	/** Is this a message about the thing with this name, and not its value? In doubt it is not. */
	private function jlIsSentence(string $name, string $between, string $value, bool $cookie): bool
	{
		if (!preg_match('/\A:\s/', $between) || preg_match(self::MIXED, $value)) {
			return false;
		}
		if (preg_match(self::STATUS, $value) && !preg_match('/["\'`]/', $value)) {
			return true;
		}
		// Two plain words at the start; the name says it is a part of a program, or a cookie has no =.
		return preg_match('/\A[A-Za-z][A-Za-z\']+ [A-Za-z\d][A-Za-z\d\']*(?![\w=])/', $value) === 1
			&& (preg_match(self::THINGS, $name) || preg_match(self::EXTENSIONS, $name)) && !($cookie && str_contains($value, '='));
	}

	/** @return array{0: int, 1: int} where the value at $from starts and ends, without its quotes */
	private function jlValue(string $text, int $from, string $kind, bool $header): array
	{
		$size = strlen($text);
		if (preg_match('/\G(\\\\*)(["\'`])/', $text, $m, 0, $from)) {
			// The same number of backslashes in front of the closing quote: JSON inside JSON.
			$start = $from + strlen($m[0]);
			$at    = $start;
			while (($quote = strpos($text, $m[2], $at)) !== false) {
				// SQL writes a quote in a text twice.
				if ($m[1] === '' && $quote > $start && ($text[$quote + 1] ?? '') === $m[2] && preg_match('/\G..[^\s,;)\]}]/', $text, $x, 0, $quote)) {
					$at = $quote + 2;
					continue;
				}
				$slashes = $quote - strlen(rtrim(substr($text, $start, $quote - $start), '\\')) - $start;
				// A quote in the middle of a word, with another one behind it on the line, belongs to the value.
				if (($slashes === strlen($m[1]) || ($m[1] === '' && $slashes % 2 === 0)) && !preg_match('/\G.\w[^\n]*?' . $m[2] . '(?!\w)/', $text, $x, 0, $quote)) {
					// Text that goes on right behind the quote is a part of it too.
					return [$start, preg_match('/\G.\w[^\s"\'&,;<>)\]}]*/', $text, $x, 0, $quote) ? $quote + strlen($x[0]) : $quote - strlen($m[1])];
				}
				$at = $quote + 1;
			}

			return [$start, $size];
		}
		$at = $from;
		// What dumps write in front of the bracket of an array or object.
		if ($kind !== 'phone' && $kind !== 'user' && preg_match('/\G(?:array(?::\d+|\(\d+\))?|object\([^()\n]{1,100}\)#\d+ \(\d+\)|[\w\\\\]{1,100} Object)\s{0,60}(?=[\[({][ \t]*\n)/i', $text, $m, 0, $from)) {
			$from += strlen($m[0]);
			$at    = $from;
		}
		if (preg_match('/\G\[(?:hidden(?: key| card number)?|name|phone|email|ip)\]/', $text, $m, 0, $from)) {
			$at += strlen($m[0]);
			if ($kind === 'user' || $kind === 'phone') {
				return [$from, $at];
			}
		} elseif (str_contains('[{(', $text[$from]) && $kind !== 'phone') {
			$deep = 0;
			for ($at = $size, $i = $from; $i < $size; $i++) {
				$deep += str_contains('[{(', $text[$i]) ? 1 : (str_contains(']})', $text[$i]) ? -1 : 0);
				if ($deep === 0) {
					$at = $i + 1;
					break;
				}
			}
			if (!preg_match('/\G[^\s"\'&,;|<>)\]}\\\\]/', $text, $m, 0, $at)) {
				return [$from, $at];
			}
		} elseif ($kind === 'phone') {
			return [$from, $from + (preg_match('/\G[+(]?\d(?:[ ().\/\-]{0,3}\d){4,}/', $text, $m, 0, $from) ? strlen($m[0]) : 0)];
		} elseif ($kind === 'user') {
			return [$from, preg_match('/\G[^&,;"\'\s\\\\|<>)\]}]+(?: \p{Lu}[\p{L}\'\-]+){0,3}/u', $text, $m, 0, $from) ? $from + strlen($m[0]) : $from];
		} elseif (($kind === 'word' || $kind === 'words') && preg_match('/\G(?:Bearer|Basic|Digest|Token|Negotiate|NTLM|ApiKey)\s+(?=\S)/i', $text, $m, 0, $from)) {
			$at += strlen($m[0]);
		}
		$ends = match (true) {
			$header         => "\"'\n\\",
			$kind === 'long' => "&,;\"'\n\\|<>)]}",
			$kind === 'word' => "&,;\"'\n\r\t \\|<>)]}",
			default          => "&,;\"'\n\t\\|<>)]}" . ($kind === 'person' ? ' ' : ''),
		};
		$next = '["\']?[\w.\-\[\]%]{1,60}\\\\*["\']?\s?(?:=|:|%3D)';
		// Signs in the middle of the value are a part of it, unless the next name follows; behind a password a comma alone does not end it.
		$stop = '/\G(?:\\\\*["\'](?!\w)|\\\\[nrtu"\'\/\\\\]|[&|<>)\]}]+(?:\s|\z|\/|\\\\*["\'])|[&,;|<>)\]}]+' . $next . '|[,;]+' . ($kind === 'long' ? '(?:\s*\z|\/|\\\\*["\']|\s{1,3}' . $next . ')' : '(?:\s|\z|\/|\\\\*["\'])') . ')/i';
		while (($at += strcspn($text, $ends, $at)) < $size) {
			if ($text[$at] === ' ' && $kind === 'person') {
				if (preg_match('/\G +["\'\[(]?[\w.\-]{2,60}["\'\])]?(?:=|:\s)/', $text, $m, 0, $at)) {
					break;
				}
			} elseif ($text[$at] === ')' && ($kind === 'long' || $kind === 'words') && !$this->jlCloses($text, $from, $at)) {
				$at++;
				continue;
			} elseif (ctype_space($text[$at]) || preg_match($stop, $text, $m, 0, $at)) {
				break;
			}
			$at++;
		}

		return [$from, min($at, $size)];
	}

	/** Does the bracket at $at close one that was opened in front of the value, as in (password: x)? */
	private function jlCloses(string $text, int $from, int $at): bool
	{
		$value = substr($text, $from, $at - $from);
		if (substr_count($value, '(') > substr_count($value, ')')) {
			return false;
		}
		$start = strrpos(substr($text, 0, $from), "\n");
		$line  = substr($text, $start === false ? 0 : $start, $from - (int) $start);

		return substr_count($line, '(') > substr_count($line, ')');
	}

	/** The folder of the site on the server, in the ways it is written in logs. */
	private function jlWithoutSitePath(string $text): string
	{
		foreach (array_unique([JPATH_ROOT, (string) realpath(JPATH_ROOT)]) as $root) {
			if (strlen($root) < 4) {
				continue;
			}
			$parts = array_map(static fn ($p) => preg_quote($p, '/'), preg_split('/[\/\\\\]+/', $root));
			$text  = $this->jlSwap('/' . implode('(?:\\\\*\/|\\\\+)', $parts) . '(?![\w\-])/' . (DIRECTORY_SEPARATOR === '\\' ? 'i' : ''), '[site]', $text);
		}

		return $text;
	}

	private function jlSwap(string $pattern, string|\Closure $with, string $text): string
	{
		$text = is_string($with) ? preg_replace($pattern, $with, $text) : preg_replace_callback($pattern, $with, $text);

		return $text ?? throw new \OverflowException();
	}

	private function jlMatches(string $pattern, string $text): bool
	{
		$found = preg_match($pattern, $text);

		return $found === false ? throw new \OverflowException() : $found === 1;
	}

	/** The mark, with as many line breaks as the text it stands for, so that lines keep their place. */
	private static function jlSameLines(string $text, string $mark): string
	{
		return $mark . str_repeat("\n", substr_count($text, "\n"));
	}

	/** 13 to 19 digits that add up the way card numbers do. */
	private static function jlIsCard(string $text): bool
	{
		$digits = (string) preg_replace('/\D/', '', $text);
		$sum    = 0;
		foreach (array_reverse(str_split($digits)) as $i => $digit) {
			$n    = (int) $digit * ($i % 2 + 1);
			$sum += $n > 9 ? $n - 9 : $n;
		}

		return strlen($digits) >= 13 && strlen($digits) <= 19 && $sum % 10 === 0;
	}
}
