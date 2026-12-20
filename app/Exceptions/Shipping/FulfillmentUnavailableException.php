<?php

namespace App\Exceptions\Shipping;

use RuntimeException;

/**
 * Fulfillment cannot be performed right now: the driver is not implemented
 * or not configured, the aggregator rejected the request (for example an
 * insufficient balance), or the courier cannot be booked automatically.
 * Callers show the message to the merchant and keep the manual flow
 * available; the order is never left in a half-booked state.
 */
class FulfillmentUnavailableException extends RuntimeException {}
