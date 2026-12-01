<?php

declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';

use App\Service\{CoachCalendar, FitensisBillingSandbox, GymStore, CoachingSchema};
use App\Controller\BodyCompositionController;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

function check(bool $value,string $label): void {if (!$value) throw new RuntimeException($label); echo 'OK: '.$label.PHP_EOL;}
check(CoachCalendar::utc('2026-12-02T08:00')==='2026-12-02 07:00:00','Paris 08:00 -> UTC 07:00');
check(CoachCalendar::utc('2026-12-02T10:00')==='2026-12-02 09:00:00','Paris 10:00 -> UTC 09:00');
check(CoachCalendar::overlaps('07:00','09:00','08:00','10:00'),'chevauchement refuse');
check(!CoachCalendar::overlaps('07:00','09:00','09:00','10:00'),'creneaux consecutifs autorises');
check(count(CoachCalendar::split('2026-12-02T08:00','2026-12-02T18:00',120,0))===5,'cinq seances successives de deux heures');
check(count(CoachCalendar::split('2026-12-02T08:00','2026-12-02T18:00',120,15))===4,'pause entre seances');
check(CoachCalendar::week('2026-12-02')['start']->format('Y-m-d')==='2026-11-30','semaine du 2 decembre');
foreach (['2026-02-30T09:00','2026-03-29T02:30','2026-10-25T02:30'] as $bad) {
    try {CoachCalendar::utc($bad);throw new RuntimeException('Invalid date accepted');} catch (InvalidArgumentException) {echo 'OK: date invalide / changement horaire refuse'.PHP_EOL;}
}
$quote=FitensisBillingSandbox::quote(3000,300);
check($quote['fee_cents']===90 && $quote['coach_cents']===2910,'repartition en centimes, exemple non contractuel');
$sub=FitensisBillingSandbox::parameters('subscription',500,null,'','https://example.com');
check($sub['line_items'][0]['price_data']['recurring']['interval']==='month','abonnement mensuel de test');
$payment=FitensisBillingSandbox::parameters('coaching',3000,300,'acct_test123','https://example.com');
check($payment['payment_intent_data']['application_fee_amount']===90,'commission Stripe Connect de test');
$called=0;
$mock=new MockHttpClient(function($method,$url,$options)use(&$called){$called++;check($method==='POST' && $url==='https://api.stripe.com/v1/checkout/sessions','endpoint Stripe test simule');return new MockResponse(json_encode(['livemode'=>false,'url'=>'https://checkout.stripe.com/c/pay/cs_test_example']));});
$billing=new FitensisBillingSandbox($mock);
foreach ([['sk_test_example',false],['sk_live_example',true]] as [$key,$enabled]) {try {$billing->createTestCheckout($key,$enabled,$sub);throw new RuntimeException('Billing guard failed');} catch(LogicException){}}
check($called===0,'aucun appel si paiement desactive ou cle reelle');
check($billing->createTestCheckout('sk_test_example',true,$payment)==='https://checkout.stripe.com/c/pay/cs_test_example' && $called===1,'Checkout mocke sans appel externe');
$charts=BodyCompositionController::charts([['date'=>'2026-11-01','weight'=>80,'muscle_mass'=>34,'body_fat'=>20,'waist'=>null],['date'=>'2026-12-01','weight'=>78,'muscle_mass'=>35,'body_fat'=>19,'waist'=>null]]);
check(count($charts)===3 && $charts[0]['delta']===-2.0 && $charts[1]['delta']===1.0,'courbes mesures et valeurs manquantes');
if (!in_array('sqlite', PDO::getAvailableDrivers(),true)) {echo "SKIP: PDO SQLite indisponible. Test DBAL a executer avec l'extension.\n"; exit(0);}
$dir=sys_get_temp_dir().'/fitensis-coach-'.bin2hex(random_bytes(6));mkdir($dir);
try {
    $store=new GymStore($dir,'sqlite:///'.$dir.'/test.db',new Symfony\Component\HttpFoundation\RequestStack());
    $store->init(); $store->init(); $db=$store->db();
    for($i=1;$i<=3;$i++) $db->insert('users',['name'=>'Test '.$i,'email'=>'test'.$i.'@example.com','password'=>'unused','role'=>$i===1?'coach':'member']);
    $db->insert('measurements',['user_id'=>2,'date'=>'2026-12-01','weight'=>78,'muscle_mass'=>35]);
    check((float)$db->fetchOne('SELECT muscle_mass FROM measurements WHERE user_id=2')===35.0,'mesures integrees au carnet');
    $sid=$store->insertAndGetId('coach_slots',['coach_id'=>1,'starts_at'=>'2026-12-02 07:00:00','ends_at'=>'2026-12-02 09:00:00']);
    $row=['slot_id'=>$sid,'member_id'=>2,'status'=>'confirmed','created_at'=>'2026-12-01 09:00:00'];
    $db->insert('coach_bookings',$row);
    try {$db->insert('coach_bookings',$row);throw new RuntimeException('Double booking accepted');} catch(Doctrine\DBAL\Exception\UniqueConstraintViolationException){}
    check((int)$db->fetchOne('SELECT COUNT(*) FROM coach_bookings')===1,'index unique par participant');
    $db->update('coach_bookings',['status'=>'cancelled'],['slot_id'=>$sid]);$db->insert('coach_bookings',array_replace($row,['member_id'=>3]));
    check((int)$db->fetchOne("SELECT COUNT(*) FROM coach_bookings WHERE status='confirmed'")===1,'annulation libere le creneau');
    $db->update('coach_slots',['capacity'=>2],['id'=>$sid]);
    $db->insert('coach_bookings',$row);
    check((int)$db->fetchOne("SELECT COUNT(*) FROM coach_bookings WHERE status='confirmed'")===2,'deux participants distincts dans une seance collective');
    $db->close();
} finally {foreach(glob($dir.'/*')?:[] as $file)unlink($file);rmdir($dir);}
