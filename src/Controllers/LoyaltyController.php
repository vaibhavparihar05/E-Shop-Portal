<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\LoyaltyRepository;
use App\Services\LoyaltyService;

final class LoyaltyController
{
    public function __construct(private LoyaltyRepository $loyalty) {}

    public function index(): void
    {
        $user = current_user();
        if ($user === null) {
            flash('error', 'Please sign in to see your loyalty points.');
            redirect('/login');
        }
        $userId = (int) $user['id'];
        view('loyalty', [
            'title' => 'Loyalty points — E-Shop Portal',
            'summary' => $this->loyalty->summaryForUser($userId),
            'pendingPoints' => $this->loyalty->pendingPointsForUser($userId),
            'history' => $this->loyalty->historyForUser($userId),
            'rules' => [
                'earn_per_100' => (int) round(LoyaltyService::EARN_RATE * 100),
                'point_value' => LoyaltyService::POINT_VALUE_INR,
                'max_fraction' => LoyaltyService::MAX_REDEEM_FRACTION,
                'min_redeem' => LoyaltyService::MIN_REDEEM_POINTS,
                'expiry_days' => LoyaltyService::EXPIRY_DAYS,
            ],
        ]);
    }
}
