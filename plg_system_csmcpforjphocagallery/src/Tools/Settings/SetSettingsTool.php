<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Settings;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/**
 * Phoca Gallery's Options save: only names config.xml defines, list values
 * from its options, HTML through the Text Filters, merged into the stored
 * params of com_phocagallery.
 */
final class SetSettingsTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use SettingsSupportTrait;

	public function getName(): string { return 'set_phocagallery_settings'; }

	public function getDescription(): string
	{
		return 'Change Phoca Gallery Options: {name: value} for any setting get_phocagallery_settings lists (list settings take '
			. 'one of their values). Needs the Options permission. Settings that weaken upload safety (re-encoding, folder '
			. 'hardening, folder permissions) or go into the gallery\'s JavaScript need a Super User. After changing thumbnail '
			. 'sizes, run create_phocagallery_thumbnails with recreate: true.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => ['settings' => ['type' => 'object', 'description' => '{name: value}']],
			'required'   => ['settings'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor, 'core.admin');

		$changes = (array) ($arguments['settings'] ?? []);

		if (!$changes) {
			throw new \InvalidArgumentException('settings is empty.');
		}

		$fields = $this->pgSettingFields();
		$params = $this->pgParams();
		$before = [];
		$clean  = [];

		foreach ($changes as $name => $value) {
			$name = (string) $name;

			if (!isset($fields[$name])) {
				throw new \InvalidArgumentException('"' . $name . '" is not a Phoca Gallery setting (get_phocagallery_settings lists them).');
			}

			if (\in_array($name, self::$PG_SUPERUSER_SETTINGS, true) && !$actor->authorise('core.admin')) {
				throw new \RuntimeException('Changing "' . $name . '" needs a Super User (it affects upload safety or the gallery\'s JavaScript).');
			}

			$f = $fields[$name];

			if (\is_array($value) || \is_object($value)) {
				if (!$f['multiple']) {
					throw new \InvalidArgumentException($name . ' takes a single value.');
				}

				$value = array_values(array_map('strval', (array) $value));
			} else {
				$value = \is_bool($value) ? (string) (int) $value : (string) $value;
			}

			if ($f['options'] && !$f['multiple'] && \in_array($f['type'], ['list', 'radio'], true) && !\array_key_exists($value, $f['options'])) {
				throw new \InvalidArgumentException($name . ' must be one of: ' . implode(', ', array_map('strval', array_keys($f['options']))) . '.');
			}

			if ($name === 'categories_description') {
				$value = \Joomla\CMS\Component\ComponentHelper::filterText((string) $value);
			} elseif (\is_string($value) && \in_array($f['type'], ['text', 'textarea'], true) && !\in_array($name, self::$PG_SUPERUSER_SETTINGS, true)) {
				// Phoca Gallery prints some of these into HTML attributes: no tags, no double quotes.
				$value = trim(str_replace('"', '', strip_tags($value)));

				// A size or count (its default is a whole number) must stay a number.
				if (preg_match('/^-?[0-9]+$/', (string) $f['default']) && $value !== '' && !preg_match('/^-?[0-9]+$/', $value)) {
					throw new \InvalidArgumentException($name . ' must be a whole number.');
				}
			}

			$before[$name] = \in_array($name, self::$PG_SECRET_SETTINGS, true) ? '(hidden)' : $params->get($name, $f['default']);
			$clean[$name]  = $value;
			$params->set($name, $value);
		}

		$db = $this->db;
		$db->setQuery(
			'UPDATE ' . $db->quoteName('#__extensions') . ' SET params = ' . $db->quote($params->toString()) . " WHERE type = 'component' AND element = 'com_phocagallery'"
		)->execute();

		// ComponentHelper caches component params per request and in the _system cache group.
		try {
			\Joomla\CMS\Factory::getCache('_system', '')->clean();
		} catch (\Throwable $e) {
			// Best effort.
		}

		$saved = $this->pgParams();
		$after = [];

		foreach (array_keys($clean) as $name) {
			$after[$name] = \in_array($name, self::$PG_SECRET_SETTINGS, true) ? ((string) $saved->get($name) !== '' ? '(set)' : '(not set)') : $saved->get($name);
		}

		return ToolResult::json(['ok' => true, 'before' => $before, 'after' => $after]);
	}
}
