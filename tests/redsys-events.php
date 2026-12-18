<?php
namespace AmirBooking\Payments {
    interface PaymentGatewayInterface {}
    class PaymentEvent {
        const SUCCEEDED = 'paid', FAILED = 'failed', REFUNDED = 'refund';
        public $result;
        function __construct($result) { $this->result = $result; }
    }
}
namespace RedsysForTourFlow {
    if (isset($_SERVER['REQUEST_METHOD'])) exit;
    define('ABSPATH', __DIR__);
    class Signature {
        static function decode_params($encoded) { return json_decode(base64_decode($encoded), true); }
    }
    require __DIR__.'/../redsys-for-tourflow/includes/class-rftf-gateway.php';
    $gateway = new Gateway();
    foreach ([['0','0000','paid'],['0','0099','paid'],['0','0100','failed'],['0','abc',null],
              ['3','0900','refund'],['3','0000',null],['9','0000',null],[null,'0000',null]] as [$type,$code,$expected]) {
        $body = http_build_query([
            'Ds_SignatureVersion'=>'HMAC_SHA512_V2', 'Ds_Signature'=>'fixture',
            'Ds_MerchantParameters'=>base64_encode(json_encode(['Ds_Order'=>'1234','Ds_Response'=>$code,'Ds_TransactionType'=>$type]))
        ]);
        $event = $gateway->parse_webhook_event($body);
        if (($event->result ?? null) !== $expected) throw new \Exception("Unexpected event $type / $code");
    }
    echo "OK Redsys events\n";
}
