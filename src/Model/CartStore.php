<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Math\Random;

/**
 * Reads and writes the module's tables and the quote/order data the reminders need.
 */
class CartStore
{
    public const TABLE = 'meetmage_abandoned_cart';
    public const TABLE_UNSUBSCRIBE = 'meetmage_abandoned_cart_unsubscribe';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_RECOVERED = 'recovered';
    public const STATUS_UNSUBSCRIBED = 'unsubscribed';
    public const STATUS_CLOSED = 'closed';

    /**
     * @var ResourceConnection
     */
    private ResourceConnection $resource;

    /**
     * @var Random
     */
    private Random $random;

    /**
     * @param ResourceConnection $resource
     * @param Random $random
     */
    public function __construct(ResourceConnection $resource, Random $random)
    {
        $this->resource = $resource;
        $this->random = $random;
    }

    /**
     * Active carts with items and an email address, idle for at least $minIdleHours.
     *
     * Rows include the quote fields and the tracking row (prefixed ac_) when one exists.
     *
     * @param int $minIdleHours
     * @param int $maxAgeDays
     * @param int $limit
     * @return array<int,array<string,mixed>>
     */
    public function getCandidates(int $minIdleHours, int $maxAgeDays, int $limit = 500): array
    {
        $connection = $this->connection();
        $now = time();
        $select = $connection->select()
            ->from(
                ['q' => $this->resource->getTableName('quote')],
                [
                    'quote_id' => 'entity_id', 'store_id', 'customer_id', 'customer_email',
                    'customer_firstname', 'customer_lastname', 'updated_at', 'base_subtotal',
                    'base_grand_total', 'items_count'
                ]
            )
            ->joinLeft(
                ['ac' => $this->resource->getTableName(self::TABLE)],
                'ac.quote_id = q.entity_id',
                [
                    'ac_id' => 'entity_id', 'ac_emails_sent' => 'emails_sent', 'ac_last_sent_at' => 'last_sent_at',
                    'ac_status' => 'status', 'ac_token' => 'token', 'ac_coupon_code' => 'coupon_code'
                ]
            )
            ->where('q.is_active = ?', 1)
            ->where('q.items_count > 0')
            ->where("q.customer_email IS NOT NULL AND q.customer_email <> ''")
            ->where('q.updated_at <= ?', gmdate('Y-m-d H:i:s', $now - $minIdleHours * 3600))
            ->where('q.updated_at >= ?', gmdate('Y-m-d H:i:s', $now - $maxAgeDays * 86400))
            ->where('ac.entity_id IS NULL OR ac.status = ?', self::STATUS_ACTIVE)
            ->order('q.updated_at DESC')
            ->limit($limit);
        return $connection->fetchAll($select);
    }

    /**
     * Tracking row for a quote, or null.
     *
     * @param int $quoteId
     * @return array<string,mixed>|null
     */
    public function getByQuoteId(int $quoteId): ?array
    {
        $connection = $this->connection();
        $row = $connection->fetchRow(
            $connection->select()->from($this->table())->where('quote_id = ?', $quoteId)
        );
        return $row ?: null;
    }

    /**
     * Tracking row for a restore/unsubscribe token, or null.
     *
     * @param string $token
     * @return array<string,mixed>|null
     */
    public function getByToken(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9]{32,64}$/', $token)) {
            return null;
        }
        $connection = $this->connection();
        $row = $connection->fetchRow(
            $connection->select()->from($this->table())->where('token = ?', $token)
        );
        return $row ?: null;
    }

    /**
     * Create the tracking row for a cart and return it.
     *
     * @param int $quoteId
     * @param int $storeId
     * @param int|null $customerId
     * @param string $email
     * @param string $name
     * @return array<string,mixed>
     */
    public function create(int $quoteId, int $storeId, ?int $customerId, string $email, string $name): array
    {
        $this->connection()->insertOnDuplicate(
            $this->table(),
            [
                'quote_id' => $quoteId,
                'store_id' => $storeId,
                'customer_id' => $customerId,
                'customer_email' => $email,
                'customer_name' => $name !== '' ? $name : null,
                'token' => $this->random->getRandomString(40),
                'status' => self::STATUS_ACTIVE,
            ],
            ['customer_email', 'customer_name']
        );
        return (array) $this->getByQuoteId($quoteId);
    }

    /**
     * Record that a reminder went out.
     *
     * @param int $id
     * @param int $emailsSent
     * @param float $cartTotal
     * @param string|null $couponCode
     * @return void
     */
    public function markSent(int $id, int $emailsSent, float $cartTotal, ?string $couponCode): void
    {
        $data = [
            'emails_sent' => $emailsSent,
            'last_sent_at' => gmdate('Y-m-d H:i:s'),
            'cart_total' => $cartTotal,
        ];
        if ($couponCode !== null && $couponCode !== '') {
            $data['coupon_code'] = $couponCode;
        }
        $this->connection()->update($this->table(), $data, ['entity_id = ?' => $id]);
    }

    /**
     * Set the status of a tracking row.
     *
     * @param int $id
     * @param string $status
     * @return void
     */
    public function setStatus(int $id, string $status): void
    {
        $this->connection()->update($this->table(), ['status' => $status], ['entity_id = ?' => $id]);
    }

    /**
     * Count a click on the restore link.
     *
     * @param int $id
     * @return void
     */
    public function recordClick(int $id): void
    {
        $connection = $this->connection();
        $connection->update(
            $this->table(),
            [
                'clicks' => new Expression('clicks + 1'),
                'clicked_at' => new Expression(
                    $connection->quoteInto('IFNULL(clicked_at, ?)', gmdate('Y-m-d H:i:s'))
                ),
            ],
            ['entity_id = ?' => $id]
        );
    }

    /**
     * Close the sequence for a quote that became an order. Returns whether a reminder had been sent.
     *
     * @param int $quoteId
     * @param int $orderId
     * @param string $incrementId
     * @param float $baseGrandTotal
     * @return bool
     */
    public function markOrdered(int $quoteId, int $orderId, string $incrementId, float $baseGrandTotal): bool
    {
        $row = $this->getByQuoteId($quoteId);
        if ($row === null) {
            return false;
        }
        $recovered = (int) $row['emails_sent'] > 0;
        $this->connection()->update(
            $this->table(),
            [
                'status' => $recovered ? self::STATUS_RECOVERED : self::STATUS_CLOSED,
                'order_id' => $orderId,
                'order_increment_id' => $incrementId,
                'recovered_amount' => $recovered ? $baseGrandTotal : null,
            ],
            ['entity_id = ?' => (int) $row['entity_id']]
        );
        return $recovered;
    }

    /**
     * Whether the address has opted out of reminders.
     *
     * @param string $email
     * @return bool
     */
    public function isUnsubscribed(string $email): bool
    {
        $connection = $this->connection();
        return (bool) $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName(self::TABLE_UNSUBSCRIBE), ['entity_id'])
                ->where('email = ?', $this->normalise($email))
        );
    }

    /**
     * Opt an address out of reminders and stop its open sequences.
     *
     * @param string $email
     * @return void
     */
    public function unsubscribe(string $email): void
    {
        $email = $this->normalise($email);
        if ($email === '') {
            return;
        }
        $connection = $this->connection();
        $connection->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE_UNSUBSCRIBE),
            ['email' => $email],
            ['email']
        );
        $connection->update(
            $this->table(),
            ['status' => self::STATUS_UNSUBSCRIBED],
            ['LOWER(customer_email) = ?' => $email, 'status = ?' => self::STATUS_ACTIVE]
        );
    }

    /**
     * Whether the address placed an order at or after the given time (any cart, any store).
     *
     * @param string $email
     * @param string $since UTC 'Y-m-d H:i:s'
     * @return bool
     */
    public function hasOrderSince(string $email, string $since): bool
    {
        $connection = $this->resource->getConnection('sales');
        return (bool) $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName('sales_order', 'sales'), ['entity_id'])
                ->where('customer_email = ?', $email)
                ->where('created_at >= ?', $since)
                ->limit(1)
        );
    }

    /**
     * Whether the address is a subscribed newsletter subscriber of the store.
     *
     * @param string $email
     * @param int $storeId
     * @return bool
     */
    public function isNewsletterSubscriber(string $email, int $storeId): bool
    {
        $connection = $this->resource->getConnection();
        return (bool) $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName('newsletter_subscriber'), ['subscriber_id'])
                ->where('subscriber_email = ?', $email)
                ->where('store_id = ?', $storeId)
                ->where('subscriber_status = ?', 1)
                ->limit(1)
        );
    }

    /**
     * Totals for the report, optionally since a UTC date.
     *
     * @param string|null $since
     * @return array<string,float|int>
     */
    public function getTotals(?string $since = null): array
    {
        $connection = $this->connection();
        $select = $connection->select()->from($this->table(), [
            'carts' => new Expression('COUNT(*)'),
            'emails' => new Expression('COALESCE(SUM(emails_sent), 0)'),
            'clicked' => new Expression('SUM(clicked_at IS NOT NULL)'),
            'recovered' => new Expression("SUM(status = '" . self::STATUS_RECOVERED . "')"),
            'revenue' => new Expression('COALESCE(SUM(recovered_amount), 0)'),
            'unsubscribed' => new Expression("SUM(status = '" . self::STATUS_UNSUBSCRIBED . "')"),
        ])->where('emails_sent > 0');
        if ($since !== null) {
            $select->where('last_sent_at >= ?', $since);
        }
        $row = $connection->fetchRow($select) ?: [];
        return [
            'carts' => (int) ($row['carts'] ?? 0),
            'emails' => (int) ($row['emails'] ?? 0),
            'clicked' => (int) ($row['clicked'] ?? 0),
            'recovered' => (int) ($row['recovered'] ?? 0),
            'revenue' => (float) ($row['revenue'] ?? 0),
            'unsubscribed' => (int) ($row['unsubscribed'] ?? 0),
        ];
    }

    /**
     * Most recent carts that got at least one reminder.
     *
     * @param int $limit
     * @return array<int,array<string,mixed>>
     */
    public function getRecent(int $limit = 50): array
    {
        $connection = $this->connection();
        return $connection->fetchAll(
            $connection->select()
                ->from($this->table())
                ->where('emails_sent > 0')
                ->order('last_sent_at DESC')
                ->limit($limit)
        );
    }

    /**
     * Lower-case, trimmed email.
     *
     * @param string $email
     * @return string
     */
    private function normalise(string $email): string
    {
        return strtolower(trim($email));
    }

    /**
     * Connection for the quote and module tables.
     *
     * @return AdapterInterface
     */
    private function connection(): AdapterInterface
    {
        return $this->resource->getConnection('checkout');
    }

    /**
     * Name of the main table.
     *
     * @return string
     */
    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE, 'checkout');
    }
}
