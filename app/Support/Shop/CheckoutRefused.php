<?php

namespace App\Support\Shop;

use RuntimeException;

/** A checkout the shop refuses; the message is shown to the customer. */
final class CheckoutRefused extends RuntimeException {}
