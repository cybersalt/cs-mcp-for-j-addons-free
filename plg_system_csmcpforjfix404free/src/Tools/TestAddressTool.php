<?php
/**
 * @package     MCP for Fix 404 Error Links
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfix404free\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class TestAddressTool extends Fix404ToolBase
{
	public function getName(): string { return 'test_fix404_address'; }

	public function getDescription(): string
	{
		return 'What Fix 404 Error Links does with an address of this site: which redirect takes it, where it leads step by step, whether it loops, and what happens when no redirect matches. Works from the saved redirects; no page is opened and nothing is counted.';
	}

	public function getInputSchema(): array
	{
		return $this->fxSchema(['address' => ['type' => 'string', 'description' => 'An address of this site: old-page?id=5, /old-page or the full address.']], ['address']);
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$address = $this->fxText($arguments, 'address', 2048) ?? throw $this->fxBad('address is required.');
		$path    = $this->fxPath($address);
		if ($this->fxOutside(trim($address))) {
			throw $this->fxBad('address must be on this site.');
		}
		$rules   = $this->fxRules(true);
		$walk    = $this->fxFollow($path, $rules);
		$also    = array_keys(array_filter($rules, fn ($r) => $this->fxMatches($path, $r)));
		$end     = $walk['end'] === 'page' ? $walk['at'] : null;
		$result = [
			'address'            => '/' . $this->fxDecoded($path),
			'steps'              => $walk['steps'],
			'loop'               => $walk['loop'],
			'matching_redirects' => $also,
			'result'             => [
				'loop'    => 'Visitors go round in circles and see a browser error.',
				'long'    => 'More than 20 redirects in a row: browsers give up and show an error.',
				'outside' => 'The visitor ends on another site.',
				'error'   => 'The visitor gets an empty page with the error code.',
				'page'    => $walk['steps'] === [] ? 'No redirect takes this address: Joomla shows the page, if it exists.' : 'Joomla shows the last address, if that page exists.',
			][$walk['end']],
		];
		if ($end !== null) {
			$result['if_that_page_is_missing'] = $this->missing($end, $rules);
		}
		$first = $walk['steps'] !== [] ? $rules[$walk['steps'][0]['redirect']] : null;
		$ties  = $first === null ? [] : array_values(array_filter($also, static fn ($id) => $id !== (int) $first['id'] && (int) $rules[$id]['ordering'] === (int) $first['ordering']));
		if ($ties !== []) {
			$result['note'] = 'Redirect ' . $first['id'] . ' has the same order number as redirect ' . implode(', ', array_slice($ties, 0, 10)) . ', so which one takes this address is not certain. move_fix404_redirect gives each redirect a number of its own.';
		}
		if (!$this->fxPluginOn('system', 'fix404errorlinks')) {
			$result['warning'] = 'The plugin System - Fix 404 Error Links is switched off, so none of this happens at the moment.';
		}

		return $this->fxAnswer($result);
	}

	private function missing(string $path, array $rules): array
	{
		$stored = $this->fxStored();
		$word   = null;
		$what   = $this->fxOnMissing($stored, $path, $word);
		$out    = ['logged' => (bool) $this->fxValue($stored, $word === null ? 'enable_logging' : 'danger_strings_logging')];
		if ($word !== null) {
			$out['danger_string'] = $word;
		}
		if ($what === null) {
			return $out + ['then' => 'The site\'s 404 page.'];
		}
		$check = $this->fxDestinationCheck($stored, $what, $rules);
		$goes  = $this->fxDestination($stored, $what);
		if (isset($goes['menu_item']['address'])) {
			$goes['menu_item']['address'] = $this->fxMenuPath((int) $goes['menu_item']['id'], $this->fxLanguageOf($path));
		}

		return $out + ['then' => 'Redirect by the option ' . ($what === 'danger' ? 'for danger strings' : 'that sends all 404 errors to one page') . '.'] + $goes
			+ $this->fxFirst('warnings', array_merge($check['loop'] !== null ? [$check['loop']] : [], $check['warnings']));
	}
}
