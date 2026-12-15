# Связи сущностей

[← README](../../README.md) · [Сущности](../entities.md)

```php
// через сервис
$links = $api->links('leads', $lead_id)->get();
$links = $api->links('leads', $lead_id)->get(['to_entity_type' => 'contacts']);

$api->links('leads', $lead_id)->add([
    'to_entity_id' => $contact_id,
    'to_entity_type' => 'contacts',
]);
$api->links('leads', $lead_id)->delete($links);
```

Предпочтительный способ — методы модели:

```php
$lead = $api->leads()->find($lead_id);

$lead->attachContact($contact);
$lead->attachContacts([$contact_id1, $contact_id2]);
$lead->detachContact($contact_id);

$lead->attachCompany($company);
$lead->detachCompany($company_id);

$contact->attachLead($lead_id);
$company->attachLead($lead_id);

$links = $lead->links()->get(['to_entity_type' => 'contacts']);
```

Коллекция связей:

```php
$links = $lead->links()->get();
$contacts = $links->contacts();
$company = $links->company();
$leads = $links->leads();
$elements = $links->catalogElements();
$links->delete();
```

Связи с неположительным `to_entity_id` при загрузке сущностей пропускаются. Так amoCRM отдаёт сломанные связи, оставшиеся после удаления и восстановления сущности: по модулю id сущность могли привязать заново (тогда связь есть и с `+id`, и с `-id`) или удалить. А `filter[id]` из одних отрицательных id amoCRM не применяет и отдаёт все сущности аккаунта. `save()` и `delete()` работают со всеми связями коллекции.

См. также: [элементы списков](catalog-elements.md#привязка-к-сделкам-и-покупателям).
