<?php

declare(strict_types=1);

namespace App\Tests\Functional\Repository;

use App\Enum\OrderStatus;
use App\Entity\Delivery;
use App\Entity\Order;
use App\Entity\Payment;
use App\Repository\OrderRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Functional-тесты счётчиков заказов/продаж дашборда через dama/doctrine-test-bundle (rollback после теста).
 * created_at проставляется Gedmo Timestampable при flush, поэтому границы периодов строятся от фактической даты созданного заказа.
 */
final class OrderRepositoryTest extends KernelTestCase {
    private OrderRepository $repository;

    private EntityManagerInterface $entityManager;

    private ?Delivery $delivery = null;

    private ?Payment $payment = null;

    protected function setUp(): void {
        parent::setUp();

        self::bootKernel();

        $manager = static::getContainer()->get('doctrine');

        $this->entityManager = $manager->getManager();

        $this->repository = $manager->getRepository(Order::class);

        // FK-ссылки на доставки/оплаты создаются один раз на тест.
        $this->delivery = new Delivery();

        $this->delivery->setTitle('Тестовая доставка');

        $this->payment = new Payment();

        $this->payment->setTitle('Тестовая оплата');

        $this->entityManager->persist($this->delivery);

        $this->entityManager->persist($this->payment);
    }

    /** Заказ с явной суммой и статусом; created_at заполняется Timestampable при flush. */
    private function createOrder(int $total, string $status): Order {
        // number уникален (колонка unique), генератор не зависит от фикстур.
        $order = new Order();

        $order->setNumber('DASH-' . bin2hex(random_bytes(8)));

        $order->setDelivery($this->delivery);

        $order->setDeliveryName((string) $this->delivery->getTitle());

        $order->setPayment($this->payment);

        $order->setPaymentName((string) $this->payment->getTitle());

        $order->setTotal($total);

        $order->setStatus($status);

        $this->entityManager->persist($order);

        return $order;
    }

    public function testCountOrdersAndSumTotalExcludeCancelled(): void {
        // Baseline снимается до flush: dama-транзакция откатывается после теста, данные фикстур не мешают.
        $baselineCount = $this->repository->countOrders();

        $baselineSum = $this->repository->sumTotal();

        // Один обычный заказ и один отменённый: count +1, sum только за обычный.
        $this->createOrder(50_000, OrderStatus::NEW->value);

        $this->createOrder(90_000, OrderStatus::CANCELLED->value);

        $this->entityManager->flush();

        self::assertSame($baselineCount + 1, $this->repository->countOrders());

        self::assertSame($baselineSum + 50_000, $this->repository->sumTotal());
    }

    /** Граница from включительна (>=): заказ виден на своём created_at и исчезает секундой позже. */
    public function testCountOrdersFromBoundaryIsInclusive(): void {
        $order = $this->createOrder(10_000, OrderStatus::NEW->value);

        $this->entityManager->flush();

        // Колонка DATETIME хранит время с точностью до секунды; микросекунды Timestampable нормализуются к границе.
        $createdAt = new \DateTimeImmutable($order->getCreatedAt()->format('Y-m-d H:i:s'));

        self::assertInstanceOf(\DateTimeImmutable::class, $createdAt);

        // На границе включительно: созданный заказ виден.
        self::assertGreaterThanOrEqual(1, $this->repository->countOrders($createdAt));

        // Секунда после границы: именно этот заказ выпадает — счётчик ровно на 1 меньше.
        self::assertSame(
            $this->repository->countOrders($createdAt) - 1,
            $this->repository->countOrders($createdAt->modify('+1 second')),
        );
    }

    /** Сумма на пустом будущем периоде нормализуется к нулю (SUM() возвращает NULL). */
    public function testSumTotalOnEmptyFutureRangeIsZero(): void {
        self::assertSame(0, $this->repository->sumTotal(new \DateTimeImmutable('2999-01-01 00:00:00')));
    }

    /** Подневные счётчики: созданные заказы попадают в день своего created_at (baseline >=, фикстуры не мешают). */
    public function testByDayCountersGroupCreatedOrdersByTheirDay(): void {
        $first = $this->createOrder(45_678, OrderStatus::NEW->value);

        $second = $this->createOrder(20_000, OrderStatus::NEW->value);

        $this->entityManager->flush();

        $dayKey = $first->getCreatedAt()->format('Y-m-d');

        self::assertSame($second->getCreatedAt()->format('Y-m-d'), $dayKey);

        // Границы одного дня вокруг даты заказа.
        $from = new \DateTimeImmutable($dayKey . ' 00:00:00');

        $to = $from->modify('+1 day');

        self::assertGreaterThanOrEqual(2, $this->repository->countOrdersByDay($from, $to)[$dayKey]);

        // Сумма копеек этого дня включает оба заказа.
        self::assertGreaterThanOrEqual(65_678, $this->repository->sumTotalByDay($from, $to)[$dayKey]);
    }

    /** Отменённый заказ не увеличивает подневные счётчики своего дня. */
    public function testByDayCountersExcludeCancelledOrders(): void {
        // Фиксированный исторический день без данных фикстур — baseline строго известен (обычно 0).
        $dayKey = '2001-03-05';

        $from = new \DateTimeImmutable($dayKey . ' 00:00:00');

        $to = $from->modify('+1 day');

        $countBefore = $this->repository->countOrdersByDay($from, $to)[$dayKey] ?? 0;

        $sumBefore = $this->repository->sumTotalByDay($from, $to)[$dayKey] ?? 0;

        // Заказ создаётся с Timestampable (created_at сегодня), затем дата переставляется прямой правкой колонки.
        $order = $this->createOrder(30_000, OrderStatus::CANCELLED->value);

        $this->entityManager->flush();

        // Timestampable проставил created_at сегодня; заказ переставляется в проверяемый исторический день.
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE orders SET created_at = :date WHERE id = :id',
            ['date' => $dayKey . ' 12:00:00', 'id' => (int) $order->getId()],
        );

        // Отменённый заказ попадает в день периода и не увеличивает ни count, ни sum этого дня.
        self::assertSame($countBefore, ($this->repository->countOrdersByDay($from, $to)[$dayKey] ?? 0));

        self::assertSame($sumBefore, ($this->repository->sumTotalByDay($from, $to)[$dayKey] ?? 0));
    }

    /** Граница to исключительна (< :to): период [created_at, created_at) пуст, +1 секунда — заказ виден. */
    public function testByDayExcludesRowsAtToBoundary(): void {
        $order = $this->createOrder(7_777, OrderStatus::NEW->value);

        $this->entityManager->flush();

        // Микросекунды Timestampable нормализуются к точности колонки DATETIME (секунды).
        $createdAt = new \DateTimeImmutable($order->getCreatedAt()->format('Y-m-d H:i:s'));

        // Период заканчивается ровно на created_at -> выборка пуста.
        self::assertCount(0, $this->repository->countOrdersByDay($createdAt, $createdAt));

        // Секунда после created_at -> день заказа присутствует.
        self::assertArrayHasKey(
            $createdAt->format('Y-m-d'),
            $this->repository->countOrdersByDay($createdAt, $createdAt->modify('+1 second')),
        );
    }

    /** Отменённый заказ с историческим created_at невидим ни в count-счётчике периода, ни в sum. */
    public function testCancelledHistoricalOrderIsInvisibleInPeriodCounters(): void {
        $dayKey = '2002-06-15';

        $from = new \DateTimeImmutable($dayKey . ' 00:00:00');

        $to = $from->modify('+1 day');

        // Заказы в период: baseline (фикстуры заказов этих дат не создают).
        self::assertSame(0, ($this->repository->countOrdersByDay($from, $to)[$dayKey] ?? 0));

        self::assertSame(0, ($this->repository->sumTotalByDay($from, $to)[$dayKey] ?? 0));

        $order = $this->createOrder(31_000, OrderStatus::CANCELLED->value);

        $this->entityManager->flush();

        // Переставляем created_at на исторический день (Timestampable проставил сегодня).
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE orders SET created_at = :date WHERE id = :id',
            ['date' => $dayKey . ' 12:00:00', 'id' => (int) $order->getId()],
        );

        // Отменённый заказ исключён фильтром статуса и из count-счётчика периода.
        self::assertSame(
            $this->repository->countOrders($from) - $this->repository->countOrders($to),
            0,
        );

        self::assertArrayNotHasKey($dayKey, $this->repository->countOrdersByDay($from, $to));
    }
}
