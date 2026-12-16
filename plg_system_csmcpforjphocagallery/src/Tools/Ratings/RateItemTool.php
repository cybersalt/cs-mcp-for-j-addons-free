<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Ratings;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/**
 * A vote cast as the MCP account, the way the gallery's stars do (site
 * controllers category.rate / detail.rate and the models' rate()): 1 to 5,
 * one vote per member per item, then Phoca Gallery's own statistics update
 * and its onVoteImage / onVoteCategory event.
 */
final class RateItemTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'rate_phocagallery_item'; }

	public function getDescription(): string
	{
		return 'Rate a Phoca Gallery category or image 1 to 5 as your own account, as the gallery\'s stars do; Phoca Gallery '
			. 'allows one vote per member per item and then updates the item\'s count and average.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'kind'    => ['type' => 'string', 'enum' => ['category', 'image']],
				'item_id' => ['type' => 'integer'],
				'rating'  => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
			],
			'required'   => ['kind', 'item_id', 'rating'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		// Voting is a change, as everywhere else in the admin: Create on Phoca Gallery.
		$this->pgRequire($actor, 'core.create');

		$image = ($arguments['kind'] ?? '') === 'image';

		if (!$image && ($arguments['kind'] ?? '') !== 'category') {
			throw new \InvalidArgumentException('kind must be "category" or "image".');
		}

		$itemId = $this->requirePositiveInt($arguments, 'item_id');
		$rating = (int) ($arguments['rating'] ?? 0);

		if ($rating < 1 || $rating > 5) {
			throw new \InvalidArgumentException('rating must be 1 to 5.');
		}

		[$table, $col, $stats, $tableClass] = $image
			? ['phocagallery_img_votes', 'imgid', 'phocagallery_img_votes_statistics', 'PhocaGalleryImgVotes']
			: ['phocagallery_votes', 'catid', 'phocagallery_votes_statistics', 'PhocaGalleryVotes'];

		if (!($image ? $this->pgImageRow($itemId) : $this->pgCategoryRow($itemId))) {
			throw new \InvalidArgumentException('No Phoca Gallery ' . ($image ? 'image' : 'category') . ' with id ' . $itemId . '.');
		}

		if ($this->pgCount($table, $col . ' = ' . $itemId . ' AND userid = ' . (int) $actor->id) > 0) {
			throw new \InvalidArgumentException('You have already rated this ' . ($image ? 'image' : 'category') . '; Phoca Gallery allows one vote per member.');
		}

		$this->pgRun($actor, function () use ($image, $tableClass, $col, $itemId, $rating, $actor): void {
			$row = $this->pgTable($tableClass);

			if (!$row->bind([$col => $itemId, 'userid' => (int) $actor->id, 'rating' => $rating])) {
				throw new \RuntimeException($row->getError());
			}

			$row->date      = gmdate('Y-m-d H:i:s');
			$row->published = 1;
			$row->ordering  = $row->getNextOrder($col . ' = ' . $itemId);

			if (!$row->check() || !$row->store()) {
				throw new \RuntimeException('Phoca Gallery did not save the vote: ' . $row->getError());
			}

			if ($image) {
				\phocagalleryimport('phocagallery.rate.rateimage');
				\PhocaGalleryRateImage::updateVoteStatistics($itemId);
			} else {
				\phocagalleryimport('phocagallery.rate.ratecategory');
				\PhocaGalleryRateCategory::updateVoteStatistics($itemId);
			}

			\Joomla\CMS\Plugin\PluginHelper::importPlugin('phocagallery');

			try {
				\Joomla\CMS\Factory::getApplication()->triggerEvent($image ? 'onVoteImage' : 'onVoteCategory', [$itemId, $rating, (int) $actor->id]);
			} catch (\Throwable $e) {
				// A third-party listener must not undo a saved vote.
			}
		});

		// Two calls at once can both pass the one-vote check; keep the first vote.
		if ($this->pgCount($table, $col . ' = ' . $itemId . ' AND userid = ' . (int) $actor->id) > 1) {
			$db  = $this->db;
			$ids = $db->setQuery('SELECT id FROM ' . $db->quoteName('#__' . $table) . ' WHERE ' . $col . ' = ' . $itemId . ' AND userid = ' . (int) $actor->id . ' ORDER BY id')->loadColumn();
			$db->setQuery('DELETE FROM ' . $db->quoteName('#__' . $table) . ' WHERE id IN (' . implode(',', array_map('intval', \array_slice($ids, 1))) . ')')->execute();
			$this->pgRun($actor, static function () use ($image, $itemId): void {
				$image ? \PhocaGalleryRateImage::updateVoteStatistics($itemId) : \PhocaGalleryRateCategory::updateVoteStatistics($itemId);
			});

			throw new \InvalidArgumentException('You have already rated this ' . ($image ? 'image' : 'category') . '; Phoca Gallery allows one vote per member.');
		}

		return ToolResult::json([
			'ok'         => true,
			'statistics' => $this->db->setQuery('SELECT count, average FROM ' . $this->db->quoteName('#__' . $stats) . ' WHERE ' . $col . ' = ' . $itemId)->loadAssoc(),
		]);
	}
}
