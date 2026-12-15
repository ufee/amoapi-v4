<?php
/**
 * amoCRM API client Links Collection
 */
namespace Ufee\AmoV4\Collections;
use Ufee\AmoV4\Models\Company;

class Links extends Entities
{
    /**
     * Get linked leads
	 * @return Leads|bool
     */
    public function leads(array $with = [])
    {
		return $this->entities('leads', $with);
	}

    /**
     * Get linked contacts
	 * @return Contacts|bool
     */
    public function contacts(array $with = [])
    {
		return $this->entities('contacts', $with);
	}

    /**
     * Get linked company
	 * @return Company|bool
     */
    public function company(array $with = [])
    {
		if (!$entities = $this->entities('companies', $with)) {
			return false;
		}
		return $entities->first();
	}

    /**
     * Get linked catalog elements
	 * @return CatalogElements|bool
     */
    public function catalogElements()
    {
		$links = $this->find('to_entity_type', 'catalog_elements');
		if (!$first = $links->first()) {
			return false;
		}
		$ids_by_catalog = [];
		foreach($links as $link) {
			$metadata = (array)$link->metadata;
			if (empty($metadata['catalog_id']) || !static::isCurrentLink($link->to_entity_id)) {
				continue;
			}
			$ids_by_catalog[$metadata['catalog_id']][(int)$link->to_entity_id] = (int)$link->to_entity_id;
		}
		$instance = $first->service->instance;
		$elements = new CatalogElements();

		foreach($ids_by_catalog as $catalog_id=>$entity_ids) {
			$service = $instance->catalogElements($catalog_id);
			$chunks = array_chunk(array_values($entity_ids), $service->getQueryArg('limit'));

			foreach($chunks as $chunk_ids) {
				$elements->merge($service->find($chunk_ids));
			}
		}
		return $elements->count() ? $elements : false;
	}

    /**
     * Get linked entities
	 * @return string $entity_type - leads/contacts/companies
	 * @return Entities|bool
     */
    public function entities(string $entity_type, array $with = [])
    {
		$links = $this->find('to_entity_type', $entity_type);
		if (!$first = $links->first()) {
			return false;
		}
		$entity_ids = [];
		foreach($links as $link) {
			if ($link->to_entity_type == $entity_type && static::isCurrentLink($link->to_entity_id)) {
				$entity_ids[(int)$link->to_entity_id] = (int)$link->to_entity_id;
			}
		}
		if (empty($entity_ids)) {
			return false;
		}
		$entity_ids = array_values($entity_ids);
		$instance = $first->service->instance;
		$service = $instance->$entity_type();

		$chunk_limit = $service->getQueryArg('limit');
		$chunks = array_chunk($entity_ids, $chunk_limit);
		$entities = $service->createCollection();

		foreach($chunks as $chunk_ids) {
			$entities->merge($service->find($chunk_ids, $with));
		}
		return $entities;
	}

    /**
     * Only add links support
	 * @return bool
     */
    public function save()
    {
		if (!$first = $this->first()) {
			return false;
		}
		$service = $first->service;
		$raw = [];
		foreach($this->items as $k=>$item) {
			$row = $item->getChangedRawData();
			$row->request_id = $item->request_id = $item->to_entity_id.'_'.$item->to_entity_type;
			$raw[]= $row;
		}
		if (!$result = $service->add($raw)) {
			return false;
		}
		foreach($result as $row) {
			$key = $row->to_entity_id.'_'.$row->to_entity_type;
			if ($model = $this->find('request_id', $key)->first()) {
				foreach($row as $field=>$val) {
					if (in_array($field, ['request_id','_links'])) {
						continue;
					}
					$model->setSilent($field, $val);
				}
				$model->_saved();
			}
		}
		return true;
	}

    /**
     * Detach entity links
	 * @return bool
     */
    public function delete()
    {
		if (!$first = $this->first()) {
			return false;
		}
		$service = $first->service;
		$raw = [];
		foreach($this->items as $k=>$item) {
			$raw[]= $item->toArray();
		}
		if (!$result = $service->delete($raw)) {
			return false;
		}
		return true;
	}

    /**
     * Is link current: amoCRM also returns broken links with negative to_entity_id
	 * (left after the entity was deleted and restored; the absolute id may have been
	 * linked again, then the link is returned as both +id and -id, or deleted),
	 * and filter[id] with only negative ids returns all account entities page by page
	 * @param mixed $id
	 * @return bool
     */
	protected static function isCurrentLink($id): bool
	{
		return is_numeric($id) && (int)$id > 0;
	}
}
