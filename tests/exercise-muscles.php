<?php
require dirname(__DIR__).'/vendor/autoload.php';
use App\Service\{ExerciseCatalog, GymStore, Nutrition, RemoteCache, Translator, FitensisBillingSandbox};
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\RequestStack;
function verify($ok, $message) { if (!$ok) throw new RuntimeException($message); echo "OK: $message\n"; }
$root=dirname(__DIR__); $nutrition=new Nutrition($root);
$cache=new RemoteCache(new MockHttpClient(),$root);
$catalog=new ExerciseCatalog(new GymStore($root,'sqlite:///unused',new RequestStack()),$nutrition,$cache,new Translator($cache,$nutrition));
foreach (['exercices-origine.json','free-exercise-db.json'] as $file) {
    $raw=json_decode(file_get_contents($root.'/data/catalogues/'.$file),true,512,JSON_THROW_ON_ERROR);
    $items=array_map(fn($e)=>$catalog->muscleProfile($catalog->normalize($e,'test','')), $raw);
    verify(count(array_filter($items,fn($e)=>$e['primaryGroups'] && $e['bodyRegion']!=='Non renseignée' && $e['primaryLabel']!=='Non renseigné'))===count($raw),count($raw).' exercices avec groupe et zone : '.$file);
    foreach($items as $item) if(array_intersect($item['primaryGroups'],$item['secondaryGroups'])) throw new RuntimeException('Groupes dupliqués');
}
$items=array_map(fn($e)=>$catalog->muscleProfile($catalog->normalize($e,'test','')),json_decode(file_get_contents($root.'/data/catalogues/exercices-origine.json'),true));
$original=current(array_filter($items,fn($e)=>$e['primaryGroup']==='chest'));
verify(ExerciseCatalog::findByName($items,$original['name'])['id']===$original['id'],'Identification par nom exact');
$alternatives=ExerciseCatalog::alternatives($items,$original,['chest','triceps']);
verify(count($alternatives)>0 && count($alternatives)<=8,'Alternatives limitées à huit');
verify(!array_filter($alternatives,fn($e)=>$e['id']===$original['id'] || !in_array('chest',$e['primaryGroups'],true)),'Même groupe principal, sans exercice initial');
$excluded=$alternatives[0]['name'];
verify(!in_array($alternatives[0]['id'],array_column(ExerciseCatalog::alternatives($items,$original,['chest'],[$excluded]),'id'),true),'Exclusion des exercices déjà présents');
verify(!ExerciseCatalog::findByName($items,'Exercice imaginaire XYZ'),'Pas de muscles inventés');
$_SERVER['FITENSIS_PRIVATE_BILLING']='0'; $_SERVER['FITENSIS_BILLING_SANDBOX']='1'; $_SERVER['FITENSIS_STRIPE_TEST_SECRET']='sk_live_fake';
verify(!FitensisBillingSandbox::privateEnabled() && !FitensisBillingSandbox::testEnabled(),'Page privée fermée et clé réelle refusée');
$_SERVER['FITENSIS_STRIPE_TEST_SECRET']='sk_test_fake';
verify(FitensisBillingSandbox::testEnabled(),'Clé de test et activation explicite requises');
$machines = array_map(fn($e)=>$catalog->muscleProfile($e), $catalog->withMachineGuides($items));
$guides = array_filter($machines,fn($e)=>!empty($e['machineGuide']));
verify(count($guides)===34,'34 fiches machines intégrées');
verify(count(array_unique(array_column($machines,'id')))===count($machines),'Identifiants uniques après fusion');
verify(!array_filter($guides,fn($e)=>!$e['primaryGroups'] || !$e['steps'] || !$e['tutorialUrl']),'Muscles, réglages et ressources pour chaque machine');
$press=ExerciseCatalog::findByName($machines,'Leg press horizontale');
verify($press && in_array('quads',$press['primaryGroups'],true),'Presse à cuisses reconnue en français');
verify(count(ExerciseCatalog::alternatives($machines,$press,['quads'],[],'machine'))>0,'Alternatives machines disponibles');
