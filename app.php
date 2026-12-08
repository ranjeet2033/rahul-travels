<?php
declare(strict_types=1);
function dataset(string $name): array {return json_decode(file_get_contents(__DIR__."/data/$name.json"),true,512,JSON_THROW_ON_ERROR);}
function h($s): string {return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function param(string $k): string {return is_string($_GET[$k]??null)?trim($_GET[$k]):'';}
function url(string $page='',array $query=[]): string {return 'index.php?'.http_build_query(['page'=>$page]+$query);}
function linkTo(string $page,string $label,string $class=''): string {return '<a class="'.h($class).'" href="'.h(url($page)).'">'.h($label).'</a>';}
function img(string $file,string $alt,string $class=''): string {return '<img loading="lazy" class="'.h($class).'" src="assets/'.h($file).'" alt="'.h($alt).'">';}
$cities=dataset('cities');$trips=dataset('trips');$links=dataset('links');$forms=dataset('forms');
$forms['offer-request']['destination']['type']='city';
$forms['partner/register']['email']=['type'=>'email','label'=>'Email','required'=>false];
$forms['bid']['vehicle_type']['type']='text';
$forms['quote']=['name'=>['label'=>'Name','type'=>'text','required'=>true],'city'=>['label'=>'Pickup city','type'=>'city','required'=>true],'phone'=>['label'=>'Mobile number','type'=>'tel','required'=>true],'email'=>['label'=>'Email address','type'=>'email'],'message'=>['label'=>'Journey details','type'=>'textarea']];
$forms['newsletter']=['email'=>['label'=>'Email address','type'=>'email','required'=>true]];
$forms['new-offer']=['from'=>['label'=>'From city','type'=>'city','required'=>true],'to'=>['label'=>'To city','type'=>'city','required'=>true],'date'=>['label'=>'Departure','type'=>'date','required'=>true],'fare'=>['label'=>'Fare (₹)','type'=>'number','required'=>true]];
$nav=[''=>'Home','todays-offers'=>"Today's Offers",'shared-taxi'=>'Shared Taxi','available-trips'=>'Available Trips','add-offer'=>'Add Offer','offer-request'=>'Offer Request','partner/register'=>'Become a Partner'];
$company=['about'=>'About us','contact'=>'Contact Us','career'=>'Career','privacy'=>'Privacy policy','terms'=>'Terms & conditions','cancellation-policy'=>'Cancellation policy','account-deletion'=>'Account deletion'];
$services=['services'=>'Our services','add-offer'=>'Add Offer','offer-request'=>'Offer Request','enquiry'=>'Enquiry','todays-offers'=>"Today's Offers",'shared-taxi'=>'Shared Taxi','refer-earn'=>'Refer & Earn'];
$titles=$nav+$company+$services+['partner/login'=>'Partner sign in','register'=>'Create an account','login'=>'Customer login','booking-form'=>'Complete your booking','search-cabs'=>'Available vehicles','bid'=>'Submit your bid','receipt'=>'Request confirmation','new-offer'=>'Create a travel offer','missing'=>'Page unavailable'];
$fleet=[['Swift Dzire','Sedan',4,'rahul-travels-swift-dzire-3d.webp',1499],['Honda Amaze','Sedan',4,'rahul-travels-honda-amaze-white-30deg-transparent.webp',1699],['Innova Crysta','MPV',7,'rahul-travels-innova-crysta-front-3d.webp',2999]];
$modes=['oneway'=>'One Way','roundtrip'=>'Round Trip','local'=>'Local Rental','shared'=>'Shared Taxi'];
function options($pairs,$sel=''):string {$html='<option value="">Select…</option>';foreach($pairs as $v=>$l)$html.='<option value="'.h($v).'"'.((string)$v===(string)$sel?' selected':'').'>'.h($l).'</option>';return $html;}
function field($n,$s,$value=''):void {
 global $cities;$type=$s['type'];$label=$s['label'];$req=!empty($s['required']);$attr=' name="'.h($n).'"'.($req?' required':'');
 echo '<label class="field '.($type==='textarea'?'wide':'').'">'.h($label).($req?' *':'');
 if($type==='city'||$type==='select'){echo '<select'.$attr.'>'.options($type==='city'?$cities:array_column($s['options'],1,0),$value).'</select>';}
 elseif($type==='textarea')echo '<textarea rows="3"'.$attr.'>'.h($value).'</textarea>';
 elseif($type==='checkbox')echo '<input type="checkbox" value="1"'.$attr.'>';
 else echo '<input type="'.h($type).'"'.$attr.($type==='tel'?' pattern="[0-9]{10}" maxlength="10" inputmode="numeric"':'').($type==='number'?' min="0"':'').' placeholder="'.h($s['placeholder']??'').'"'.($type==='file'?'':' value="'.h($value).'"').'>';
 echo '</label>';
}
function demoForm($key,$button='Submit request'):void {
 global $forms,$page,$ticket,$tripId;
 echo '<form class="formbox" method="post"><p class="note">Local demo · Use sample details. This form does not contact the travel operator.</p><input type="hidden" name="kind" value="'.h($key).'"><input type="hidden" name="token" value="'.h($_SESSION['csrf']).'"><div class="fields">';
 foreach($forms[$key] as $n=>$spec)field($n,$spec);
 echo '</div><button class="primary">'.h($button).' →</button></form>';
}
function searchBox($mode='oneway',$from='',$to=''):void {
 global $modes,$cities;
 ?>
 <div class="booking" id="bookingFormSection"><div class="modes" aria-label="Journey type"><?php foreach($modes as $k=>$label):?><button type="button" class="mode" data-mode="<?=h($k)?>" aria-pressed="<?=$k===$mode?'true':'false'?>"><?=h($label)?></button><?php endforeach?></div>
 <form method="get" action="index.php" class="journey"><input type="hidden" name="page" value="search-cabs"><input id="mode" type="hidden" name="mode" value="<?=h($mode)?>">
 <label>From<select name="from" required><?=options($cities,$from)?></select></label><label data-dest>To<select name="to" required><?=options($cities,$to)?></select></label>
 <label>Pickup date<input type="date" name="date" required min="<?=date('Y-m-d')?>" value="<?=h(param('date')?:date('Y-m-d'))?>"></label><label>Pickup time<input type="time" required name="time" value="<?=h(param('time')?:'09:00')?>"></label>
 <label data-return hidden>Return date<input type="date" name="return" min="<?=date('Y-m-d')?>"></label><label data-return hidden>Return time<input type="time" name="return_time" value="18:00"></label>
 <label data-local hidden>Rental package<select name="package"><option>4 hours / 40 km</option><option>8 hours / 80 km</option><option>12 hours / 120 km</option></select></label><label data-seats hidden>Seats<select name="seats"><?php foreach(range(1,4) as $n)echo "<option>$n</option>";?></select></label>
 <button class="primary" id="searchBtn">Find available cabs →</button></form></div><?php
}
function tripsTable($rows):void { ?><div class="triplist"><?php foreach($rows as $id=>$v):?><article class="trip" data-filter="<?=h(strtolower(implode(' ',$v)))?>" data-city="<?=h(strtolower($v[0].' '.$v[1]))?>" data-car="<?=h(strtolower($v[2]))?>"><div><small>Pickup → Drop</small><strong><?=h($v[0])?> → <?=h($v[1])?></strong></div><div class="trvehicle"><?=img(stripos($v[2],'crysta')!==false?'rZyhzz3vaKqe14fCeBB8YgDEPscwCPW1KuVGZdSL.jpg':'ce11XHtrjpfp3ivGgG4s6iXiob5NbnqxJuOy8Mtr.png',$v[2])?><small>Vehicle</small><?=h($v[2])?> <b><?=h($v[4])?></b></div><div><small>Departure</small><?=h($v[3])?></div><?=linkTo("access-bookings/$id/bid",'Bid now →','pill')?><button class="quiet printTrip" type="button">Download</button></article><?php endforeach?></div><?php }
function fleetCards($results=false):void {global $fleet;?><div class="cards"><?php foreach($fleet as $i=>$v):?><article class="card vehicle" data-category="<?=h($v[1])?>"><?=img($v[3],$v[0])?><div><small><?=h($v[1])?> · <?=$v[2]?> seats</small><h3><?=h($v[0])?></h3><?php if($results):?><p>Sample fare <b>₹<?=number_format(price($i))?></b></p><a class="pill" href="<?=h(url('booking-form',qRide()+['car'=>$i]))?>">Select vehicle →</a><?php else:?><?=linkTo('booking-form','Plan a journey →')?><?php endif?></div></article><?php endforeach?></div><?php }
function qRide():array {$q=[];foreach(['mode','from','to','date','time','return','return_time','package','seats'] as $k)if(param($k)!=='')$q[$k]=param($k);return $q;}
function price($i):int {global $fleet; $p=$fleet[$i][4];return match(param('mode')){'roundtrip'=>$p*2,'shared'=>(int)ceil($p/4)*min(4,max(1,(int)param('seats'))),'local'=>str_starts_with(param('package'),'12')?$p*2:(str_starts_with(param('package'),'8')?(int)ceil($p*1.5):$p),default=>$p};}
