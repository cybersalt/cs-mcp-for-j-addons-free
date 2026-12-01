<?php
/**
 * @package     MCP for Cybersalt Release Manager
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\EmailTemplates;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\ReleaseManagerTrait;
use Joomla\CMS\User\User;

/**
 * Edit an email template the way the admin form does: subject as plain text,
 * body through the form's filter="safehtml", template_key read-only. Saved
 * through EmailtemplateModel so the table's checks and "modified" run.
 */
final class UpdateReleaseManagerEmailTemplateTool extends AbstractTool
{
	use ReleaseManagerTrait;

	public function getName(): string { return 'update_release_manager_email_template'; }

	public function getDescription(): string
	{
		return 'Change a Release Manager email template, by id or template_key: subject (plain text, cannot be empty) and body_html '
			. '(HTML, cannot be empty; cleaned like the admin editor, so script and other unsafe markup are removed) need Edit; state (1 = sent, '
			. '0 = switched off, so Release Manager sends nothing for that notice; needs confirm:true) needs Edit State. Keep the {placeholders} the '
			. 'notice needs. The template key cannot be changed, and templates cannot be added or deleted, as in Release Manager itself.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'id'           => ['type' => 'integer', 'minimum' => 1],
				'template_key' => ['type' => 'string', 'description' => 'Picks the template instead of id. Cannot be changed.'],
				'subject'      => ['type' => 'string'],
				'body_html'    => ['type' => 'string'],
				'state'        => ['type' => 'integer', 'enum' => [0, 1]],
				'confirm'      => ['type' => 'boolean', 'description' => 'Needed to switch a template off (state 0).'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$editsText = isset($arguments['subject']) || isset($arguments['body_html']);

		if ($refusal = $this->requireReleaseManager($actor, $editsText ? 'core.edit' : '', isset($arguments['state']) ? 'core.edit.state' : '')) {
			return $refusal;
		}

		if (!$editsText && !isset($arguments['state'])) {
			return ToolResult::error('Nothing to change: send subject, body_html or state.');
		}

		$current = $this->csrmEmailTemplate($arguments);

		if (\is_string($current)) {
			return ToolResult::error($current);
		}

		$data = ['id' => $current['id']];

		if (isset($arguments['subject'])) {
			$data['subject'] = $this->csrmCleanText($arguments['subject']);

			if ($data['subject'] === '') {
				return ToolResult::error('subject cannot be empty. Nothing was saved.');
			}
		}

		if (isset($arguments['body_html'])) {
			$data['body_html'] = $this->csrmSafeHtml($arguments['body_html']);

			// An empty body would send customers and the store owner a blank email.
			// Non-breaking spaces (&nbsp;) count as empty too.
			if (preg_replace('/[\s\x{00A0}\x{200B}]+/u', '', html_entity_decode(strip_tags($data['body_html']), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === '') {
				return ToolResult::error('body_html has no text (after cleaning). To stop this notice, set state 0 instead. Nothing was saved.');
			}
		}

		if (isset($arguments['state'])) {
			$data['state'] = (int) $arguments['state'];

			if ($data['state'] === 0 && $current['state'] !== 0 && empty($arguments['confirm'])) {
				return ToolResult::error('state 0 stops Release Manager sending the "' . $current['template_key'] . '" notice at all. Send confirm:true if that is what you want. Nothing was saved.');
			}
		}

		$result = $this->saveAdminModel($this->csrmModel('Emailtemplate'), $data);
		$after  = $this->csrmEmailTemplate(['id' => $current['id']]);

		// Read back: a plugin can stop a save without the model saying so.
		$notStored = [];

		foreach ($data as $field => $value) {
			if ($field !== 'id' && (string) ($after[$field] ?? '') !== (string) $value) {
				$notStored[$field] = ['sent' => $value, 'stored' => $after[$field] ?? null];
			}
		}

		if ($notStored !== []) {
			return ToolResult::json([
				'ok'                 => false,
				'not_stored_as_sent' => $notStored,
				'error'              => $result['error'] !== '' ? $this->csrmModelError($result['error']) : 'Release Manager did not store the change.',
			], true);
		}

		$response = ['ok' => true, 'template' => $after];

		if (isset($data['body_html']) && $data['body_html'] !== (string) $arguments['body_html']) {
			$response['body_html_cleaned'] = 'The safe-HTML filter changed the body (unsafe markup removed), as Release Manager\'s editor would. The body above is what was saved.';
		}

		preg_match_all('/\{[a-z0-9_]+\}/i', $current['subject'] . ' ' . $current['body_html'], $before);
		preg_match_all('/\{[a-z0-9_]+\}/i', $after['subject'] . ' ' . $after['body_html'], $now);
		$lost = array_values(array_diff(array_unique($before[0]), $now[0]));

		if ($lost !== []) {
			$response['placeholders_removed'] = $lost;
		}

		if (!$result['ok'] && $result['error'] !== '') {
			$response['post_save_warning'] = $this->csrmModelError($result['error']);
		}

		return ToolResult::json($response);
	}
}
