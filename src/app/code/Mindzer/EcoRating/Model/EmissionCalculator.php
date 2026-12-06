<?php
declare(strict_types=1);

namespace Mindzer\EcoRating\Model;

class EmissionCalculator
{
    private const MATERIAL_UNCERTAINTY = 0.18;
    private const WEIGHT_UNCERTAINTY = 0.07;
    private const CONFIDENCE_BAND = 0.25;
    private const Z_95 = 1.6448536269514722;

    public function calculate(float $co2, string $seed): float
    {
        if ($co2 <= 0.0) {
            return 1.0;
        }

        // Combined relative std dev of N(1, sigma_m) * N(1, sigma_w):
        // Var(M*W) = sigma_m^2 + sigma_w^2 + sigma_m^2 * sigma_w^2.
        // Because $co2 cancels out of (p95 - p5) / $co2, the 90% interval spread is constant.
        $combinedStdDev = sqrt(
            self::MATERIAL_UNCERTAINTY ** 2
            + self::WEIGHT_UNCERTAINTY ** 2
            + (self::MATERIAL_UNCERTAINTY ** 2) * (self::WEIGHT_UNCERTAINTY ** 2)
        );
        $spread = 2.0 * self::Z_95 * $combinedStdDev;

        return max(0.0, min(1.0, 1.0 - ($spread - 2 * self::CONFIDENCE_BAND) / 2));
    }
}
