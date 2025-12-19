<?php declare(strict_types=1);

namespace Jgagency\DeliverytimeMailtemplate\Core\Subscriber;

use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Content\MailTemplate\Service\Event\MailBeforeValidateEvent;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class MailDeliveryTimeSubscriber implements EventSubscriberInterface
{
    private EntityRepository $productRepository;

    public function __construct(
        EntityRepository $productRepository
    ) {
        $this->productRepository = $productRepository;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            MailBeforeValidateEvent::class => 'mailBeforeSent'
        ];
    }

    public function mailBeforeSent(MailBeforeValidateEvent $event): void
    {
        $data = $event->getTemplateData();
        $order = $data['order'] ?? null;

        if (!$order instanceof OrderEntity) {
            return;
        }

        $context = $event->getContext();

        $addDeliveryTimePayload = function (OrderLineItemEntity $lineItem) use (&$addDeliveryTimePayload, $context, $order) {
            $payload = $lineItem->getPayload() ?? [];

            $productId = $lineItem->getReferencedId();
            if ($productId) {
                $criteria = new Criteria([$productId]);
                $criteria->addAssociation('deliveryTime.translation');

                $product = $this->productRepository->search($criteria, $context)->first();
                if ($product && $product->getDeliveryTime()) {
                    $deliveryTime = $product->getDeliveryTime();
                    $min = $deliveryTime->getMin();
                    $max = $deliveryTime->getMax();

                    $languageId = $order->getLanguageId(); // UUID der Sprache, die der Kunde gewählt hat
                    // Mapping von UUID zu ISO-Code (falls keine Locale verfügbar)
                    $uuidToIso = [
                        '2fbb5fe2e29a4d70aa5854ce7ce3e20b' => 'de-DE', // Deutsch
                        '9648f3385d614c55bd7cd4dc68d301cc' => 'en-GB', // Englisch
                    ];

                    $localeCode = $uuidToIso[$languageId] ?? 'de-DE';
// Mapping pro Sprache
                    $unitTranslations = [
                        'de-DE' => [
                            'day' => 'Tage',
                            'week' => 'Wochen',
                            'month' => 'Monate',
                        ],
                        'en-GB' => [
                            'day' => 'days',
                            'week' => 'weeks',
                            'month' => 'months',
                        ],
                    ];

                    $unit = $deliveryTime->getUnit(); // intern: day, week, month

// Übersetzte Einheit holen, fallback auf Original
                    $unitTranslated = $unitTranslations[$localeCode][$unit] ?? $unit;
// Lesbarer Text
                    $readable = ($min !== null && $max !== null)
                        ? ($min === $max
                            ? sprintf('%d %s', $min, $unitTranslated)
                            : sprintf('%d – %d %s', $min, $max, $unitTranslated))
                        : $name ?? '';

                    $payload['deliveryTime'] = (string)$readable;
                    $payload['deliveryTimeMin'] = (string)($min ?? '');
                    $payload['deliveryTimeMax'] = (string)($max ?? '');
                    $payload['deliveryTimeUnit'] = (string)$unit;
                }
            }

            $lineItem->setPayload($payload);

            // Kinder rekursiv bearbeiten
            foreach ($lineItem->getChildren() as $child) {
                $addDeliveryTimePayload($child);
            }
        };

        // Rekursiv über alle nestedLineItems
        foreach ($order->getNestedLineItems() as $nestedItem) {
            $addDeliveryTimePayload($nestedItem);
        }

        $event->setTemplateData($data);
    }
}