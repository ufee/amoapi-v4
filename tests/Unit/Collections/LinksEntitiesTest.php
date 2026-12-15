<?php

declare(strict_types=1);

namespace Ufee\AmoV4\Tests\Unit\Collections;

use Ufee\AmoV4\Api\Query;
use Ufee\AmoV4\Collections\Links;
use Ufee\AmoV4\Tests\Support\StubApiClient;
use Ufee\AmoV4\Tests\TestCase;

/**
 * amoCRM returns broken links with negative to_entity_id, left after the entity was deleted and restored
 * (e.g. 601 of 1329 company-to-leads links: the lead was linked again, so both +id and -id are returned,
 * or deleted),
 * and filter[id] with only negative ids returns all account entities page by page:
 * such links must not be loaded.
 */
class LinksEntitiesTest extends TestCase
{
	/** @var array<int, array> */
	private $requests = [];

	private function stubApi(): StubApiClient
	{
		$api = $this->makeStubApiClient();
		$this->requests = [];
		$api->callbacks->on('query.request.before', function (Query $query) {
			$this->requests[] = $query->args;
		});
		return $api;
	}

	private function links(StubApiClient $api, array $rows): Links
	{
		return $api->links('companies', 10)->createCollection(array_map(function (array $row) {
			return (object) $row;
		}, $rows));
	}

	private function leadsResponse(array $ids): array
	{
		return [
			'_embedded' => (object) [
				'leads' => array_map(function (int $id) {
					return (object) ['id' => $id, 'name' => 'L' . $id];
				}, $ids),
			],
		];
	}

	public function testNegativeLinkIdsAreNotRequested(): void
	{
		$api = $this->stubApi();
		$rows = [];
		foreach (range(1, 300) as $i) {
			$rows[] = ['to_entity_id' => -1000 - $i, 'to_entity_type' => 'leads'];
		}
		$rows[] = ['to_entity_id' => 1001, 'to_entity_type' => 'leads'];
		$rows[] = ['to_entity_id' => 1002, 'to_entity_type' => 'leads'];
		$rows[] = ['to_entity_id' => 1001, 'to_entity_type' => 'leads'];
		$rows[] = ['to_entity_id' => 7, 'to_entity_type' => 'contacts'];

		$api->pushResponse(200, $this->leadsResponse([1001, 1002]));
		$api->pushResponse(204, '');
		$leads = $this->links($api, $rows)->leads();

		// one chunk without negative ids and duplicates, the second request is the empty next page (204)
		$this->assertCount(2, $this->requests);
		$this->assertSame([1001, 1002], $this->requests[0]['filter']['id']);
		$this->assertCount(2, $leads);
	}

	public function testOnlyNegativeLinksLoadNothing(): void
	{
		$api = $this->stubApi();
		$links = $this->links($api, [
			['to_entity_id' => -1, 'to_entity_type' => 'leads'],
			['to_entity_id' => -2, 'to_entity_type' => 'leads'],
			['to_entity_id' => 0, 'to_entity_type' => 'leads'],
		]);

		$this->assertFalse($links->leads());
		$this->assertSame([], $this->requests);
	}

	public function testNegativeCatalogElementLinksAreNotRequested(): void
	{
		$api = $this->stubApi();
		$links = $this->links($api, [
			['to_entity_id' => -5, 'to_entity_type' => 'catalog_elements', 'metadata' => (object) ['catalog_id' => 3]],
		]);

		$this->assertFalse($links->catalogElements());
		$this->assertSame([], $this->requests);
	}

	public function testCatalogElementIdsAreDeduplicatedAsInt(): void
	{
		$api = $this->stubApi();
		$meta = (object) ['catalog_id' => 3];
		$links = $this->links($api, [
			['to_entity_id' => -5, 'to_entity_type' => 'catalog_elements', 'metadata' => $meta],
			['to_entity_id' => '5', 'to_entity_type' => 'catalog_elements', 'metadata' => $meta],
			['to_entity_id' => 5, 'to_entity_type' => 'catalog_elements', 'metadata' => $meta],
			['to_entity_id' => 6, 'to_entity_type' => 'catalog_elements', 'metadata' => $meta],
		]);
		$api->pushResponse(200, ['_embedded' => (object) ['elements' => [
			(object) ['id' => 5, 'name' => 'E5'],
			(object) ['id' => 6, 'name' => 'E6'],
		]]]);
		$api->pushResponse(204, '');

		$links->catalogElements();

		$this->assertSame([5, 6], $this->requests[0]['filter']['id']);
	}

	public function testFindWithoutValidIdsDoesNotQueryApi(): void
	{
		$api = $this->stubApi();

		$this->assertCount(0, $api->leads()->find([]));
		$this->assertCount(0, $api->leads()->find([-1, 0, '-2']));
		$this->assertSame([], $this->requests);
	}

	public function testFindDropsNonPositiveIds(): void
	{
		$api = $this->stubApi();
		$api->pushResponse(200, $this->leadsResponse([5]));
		$api->pushResponse(204, '');

		$leads = $api->leads()->find([-1, 5, 0]);

		$this->assertCount(2, $this->requests);
		$this->assertSame([5], $this->requests[0]['filter']['id']);
		$this->assertCount(1, $leads);
	}
}
