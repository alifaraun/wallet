<?php

namespace Alifaraun\Wallet\Enums;

/**
 * Governs how often LowBalanceWarning fires once a wallet's balance is at or
 * below its low_balance_threshold.
 */
enum LowBalanceMode: string
{
    // Fire only on the crossing itself (balance went from above the threshold
    // to at-or-below it). Re-arms automatically once balance recovers above
    // the threshold and crosses below it again.
    case ONCE = 'once';

    // Fire on every qualifying balance-decreasing movement while balance is
    // at or below the threshold, regardless of whether it just crossed.
    case ALWAYS = 'always';
}
