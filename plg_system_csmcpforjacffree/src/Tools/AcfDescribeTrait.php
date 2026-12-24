<?php
/**
 * @package     MCP for Advanced Custom Fields
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacffree\Tools;

\defined('_JEXEC') or die;

/** Says in words what a field type and its options take. */
trait AcfDescribeTrait
{
	/** What a list shows of a type. */
	protected function acfDescribeType(string $type, ?bool $on): array
	{
		return [
			'type'   => $type,
			'what'   => $this->acfTypeTitle($type),
			'value'  => self::$acfTypes[$type][1] ?? 'a text',
			'plugin' => $on === null ? 'not installed' : ($on ? 'on' : 'switched off'),
		];
	}

	/** @return array<string, string> option => what it takes; $pro: only those, or only the others */
	protected function acfDescribeOptions(string $type, ?bool $pro = null): array
	{
		$out = [];
		foreach ($this->acfOptions($type) as $name => $def) {
			if ($pro !== null && $def['pro'] !== $pro) {
				continue;
			}
			$start = $this->acfOptionOut($def, $this->acfDefault($def));
			$hint  = ($def['label'] !== '' ? rtrim($def['label'], ':') . ': ' : '') . $this->acfOptionHint($def, "$type.$name");
			if ($start !== null && $start !== '' && $start !== []) {
				$hint .= '; default ' . (is_string($start) ? $start : json_encode($start, JSON_UNESCAPED_SLASHES));
			}
			if ($def['showon'] !== '') {
				$hint .= '; only used with ' . str_replace(['[AND]', '[OR]', '!:', ':', 'fieldparams.', ','], [' and ', ' or ', ' other than ', ' = ', '', ' or '], (string) preg_replace('#media/[^\s:]*/([\w-]+)\.(svg|png)#', '$1', $def['showon']));
			}
			$out[$name] = $hint;
		}

		return $out;
	}

	protected function acfOptionHint(array $def, string $key): string
	{
		$file = 'the path of a file in images, files or media';

		return match ($def['kind']) {
			'bool', 'unsafe' => 'true or false',
			'choice'     => 'one of ' . implode(', ', array_map(fn ($c) => $c === '' ? '""' : (string) $c, array_keys($def['choices']))) . $this->acfProChoiceHint($key),
			'choices'    => 'a list with some of ' . implode(', ', array_keys($def['choices'])),
			'number'     => 'a whole number' . ($def['max'] < 100000 ? " from {$def['min']} to {$def['max']}" : ''),
			'pixels'     => 'pixels, a whole number',
			'hex'        => 'a colour such as #336699',
			'colour'     => 'a colour as hex, rgb() or rgba()',
			'image'      => $file . ' (a picture)',
			'file'       => $file . ' (' . implode(', ', $def['more']) . ')',
			'folder'     => 'a folder in images, files or media' . match ($def['more']) {
				'folder'  => '; may hold tags such as {acf.item.id} and {acf.field.id}',
				'gallery' => '; may hold tags such as {field.item_id} and {field.field_id}',
				default   => '',
			},
			'html'       => 'HTML, as far as the text filters of the account allow' . match ($def['more']) {
				'address'  => '; tags such as {address.city}',
				'articles' => '; tags such as {article.title} and {article.link}',
				'chained'  => '; tags such as {field.1.label} and {field.1.value}',
				'file'     => '; tags such as {acf.file.name}, {acf.file.url} and {acf.file.title}',
				'countdown' => '; the tags {days}, {hours}, {minutes} and {seconds}',
				default    => '',
			},
			'csv'        => 'lines of choices separated by commas, the first line with the names of the levels',
			'separator'  => 'one of , ; | : or a tab',
			'ids'        => 'a list of ' . $def['what'] . ' ids',
			'url'        => 'an address',
			'timeformat' => 'a time format such as H:i or g:i A',
			'class'      => 'CSS class names',
			'csssize'    => 'a size such as 400px or 100%',
			'regex'      => 'a regular expression on file names, such as \.pdf$',
			'module'     => 'the id of a site module',
			'paypal'     => 'the email address or merchant id of a PayPal account',
			'locale'     => 'a language code such as en_US',
			'currency'   => 'a currency code such as EUR',
			'country'    => 'a two-letter country code',
			'attributes' => 'HTML attributes; needs an account whose text filters allow raw HTML',
			'onclick'    => 'JavaScript; needs an account whose text filters allow raw HTML',
			'filetypes'  => 'a comma-separated list of file endings such as .pdf, .docx, .jpg',
			'place'      => '{"coordinates": "49.28,-123.12", "address": "Vancouver"}',
			'border'     => 'a border such as "1px solid #cccccc", or "none"',
			'imagesize'  => $def['fixed'] ? 'width and height such as "300x200"' : '"original", "300x200", {"width": 300} or {"height": 200}',
			'devices'    => match ($def['each']) {
				'size'    => 'a size such as 20px (' . implode(', ', $def['units']) . ')',
				'sides', 'corners' => 'one to four sizes such as "10px 20px"',
				default   => 'a whole number' . ($def['max'] < 100000 ? " from {$def['min']} to {$def['max']}" : ''),
			} . ', for all screens or per desktop, tablet and mobile',
			default      => 'a text',
		};
	}

	/** Tells which choices of a list need Pro. */
	protected function acfProChoiceHint(string $key): string
	{
		$pro = self::$acfProChoices[$key] ?? [];

		return $pro === [] ? '' : ' (' . implode(', ', $pro) . ': Pro only)';
	}
}
