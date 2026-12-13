<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Payment plan for a unit under its project's fixed financing terms, in whole
 * COP and without interest. Pure: no framework, no database.
 *
 * - Down payment = ceil(price × percent / 100), so it never falls short of
 *   the percent.
 * - The reservation is deducted from the down payment; what is left is paid
 *   in the down payment installments.
 * - If the reservation covers the whole down payment, there are no down
 *   payment installments and the surplus is deducted from the balance.
 * - The balance is paid in the balance installments, which start the month
 *   after the last down payment installment.
 * - In each stretch every installment is the integer division and the last
 *   one absorbs the remainder: reservation + all installments = price.
 */
final readonly class InstallmentPlan
{
    /**
     * @param  list<int>  $downPaymentInstallments
     * @param  list<int>  $balanceInstallments
     */
    private function __construct(
        public int $price,
        public int $reservation,
        public int $downPayment,
        public array $downPaymentInstallments,
        public int $balance,
        public array $balanceInstallments,
    ) {}

    /**
     * @throws InvalidArgumentException when a term is out of range or the
     *                                  reservation is not below the price
     */
    public static function for(
        int $price,
        int $reservation,
        int $downPaymentPercent,
        int $downPaymentInstallmentCount,
        int $balanceInstallmentCount,
    ): self {
        if ($reservation < 0 || $reservation >= $price) {
            throw new InvalidArgumentException('The reservation must be at least 0 and below the price.');
        }

        if ($downPaymentPercent < 1 || $downPaymentPercent > 100) {
            throw new InvalidArgumentException('The down payment percent must be between 1 and 100.');
        }

        if ($downPaymentInstallmentCount < 1 || $balanceInstallmentCount < 1) {
            throw new InvalidArgumentException('Every stretch needs at least one installment.');
        }

        $downPayment = intdiv($price * $downPaymentPercent + 99, 100);
        $balance = $price - max($downPayment, $reservation);

        return new self(
            price: $price,
            reservation: $reservation,
            downPayment: $downPayment,
            downPaymentInstallments: self::split(max($downPayment - $reservation, 0), $downPaymentInstallmentCount),
            balance: $balance,
            balanceInstallments: self::split($balance, $balanceInstallmentCount),
        );
    }

    /**
     * Whether the reservation pays the whole down payment.
     */
    public function reservationCoversDownPayment(): bool
    {
        return $this->downPaymentInstallments === [];
    }

    /**
     * Part of the reservation beyond the down payment, deducted from the balance.
     */
    public function reservationSurplus(): int
    {
        return max($this->reservation - $this->downPayment, 0);
    }

    /**
     * Each stretch's share of the price, in hundredths of a percent, for the
     * plan's proportion bar: the reservation, the rest of the down payment
     * (its installments) and the balance. They add up to exactly 10 000:
     * each share is rounded down and the hundredths still missing go to the
     * largest remainders (the earlier stretch first on a tie). A stretch
     * with nothing to pay has 0. Floats only here, for display: an integer
     * product could overflow with the largest prices UnitPrice allows.
     *
     * @return array{reservation: int, downPayment: int, balance: int}
     */
    public function shares(): array
    {
        $amounts = [
            'reservation' => $this->reservation,
            'downPayment' => array_sum($this->downPaymentInstallments),
            'balance' => array_sum($this->balanceInstallments),
        ];

        $shares = [];
        $remainders = [];

        foreach ($amounts as $stretch => $amount) {
            $exact = $amount / $this->price * 10_000;
            $shares[$stretch] = (int) floor($exact);
            $remainders[$stretch] = $exact - $shares[$stretch];
        }

        // Stable: on a tie, the earlier stretch keeps its place.
        arsort($remainders);

        foreach (array_slice(array_keys($remainders), 0, 10_000 - array_sum($shares)) as $stretch) {
            $shares[$stretch]++;
        }

        return $shares;
    }

    /**
     * Month-by-month schedule: month 1 is the first installment after the
     * reservation.
     *
     * @return list<array{month: int, stretch: 'down_payment'|'balance', amount: int}>
     */
    public function schedule(): array
    {
        $schedule = [];
        $month = 1;

        foreach ($this->downPaymentInstallments as $amount) {
            $schedule[] = ['month' => $month++, 'stretch' => 'down_payment', 'amount' => $amount];
        }

        foreach ($this->balanceInstallments as $amount) {
            $schedule[] = ['month' => $month++, 'stretch' => 'balance', 'amount' => $amount];
        }

        return $schedule;
    }

    /**
     * Equal installments; the last one absorbs the remainder. Nothing to pay,
     * no installments.
     *
     * @return list<int>
     */
    private static function split(int $total, int $count): array
    {
        if ($total === 0) {
            return [];
        }

        $installment = intdiv($total, $count);
        $installments = array_fill(0, $count - 1, $installment);
        $installments[] = $total - $installment * ($count - 1);

        return $installments;
    }
}
