<?php 
namespace App\Controllers;
use App\Models\Siaportal_model;
use App\Models\Agent_model;
use App\Models\User_model;
use App\Models\Emp_model;
use App\Models\Lmia_job_model;
use App\Models\Imm_type_model;
use App\Models\Type_immg_model;
use App\Models\Team_model;
use App\Models\Prospect_model;
use App\Models\Category_model;
use App\Models\Type_client_model;
use App\Models\Status_model;
use App\Models\Voice_msg_model;
use App\Models\New_form_model;
use App\Models\Adv_model;
use App\Models\Refer_model;
use App\Models\Client_document_model;

use App\Models\Account_model;

use App\Models\Client_application_model;
use codeigniter\controller;
use CodeIgniter\I18n\Time;
use CodeIgniter\HTTP\Files\UploadedFile;


class Canadian_exp_class extends BaseController
{


public function edit_canadian_exp_class($category,$id,$sid){


if ($this->request->is('post')){
	// PHP 8: these were not always set in this function -> "Undefined variable" -> Whoops page
	$fee_receipt = null; $sub_confim = null; $int_req_upload = null; $int_sub_to_ircc = null; $refusal_letter = null; $approval_letter = null;
	$assign_to = $this->request->getPost('assign_to');
	$invitation_date_final = $this->request->getPost('invitation_date_final');
	// PHP 8: form has no upload_doc field -> $newName was never set
	$newName = $this->request->getPost('upload_doc_old');



	 if($img = $this->request->getFile('upload_doc'))
        {
        
            if ($img->isValid() && ! $img->hasMoved())
            {
                $newName = $img->getRandomName();

                $img->move('./assets/resume', $newName);                
 $link='https://canada.siaimmigration.com/assets/resume/'.$newName;
}else{
$newName=$this->request->getPost('upload_doc_old');
$link='';

}

}

 if($img1 = $this->request->getFile('approval_doc'))
        {
        //	echo"hih";
        	//exit();
            if ($img1->isValid() && ! $img1->hasMoved())
            {
                $approval_doc = $img1->getRandomName();

                $img1->move('./assets/resume', $approval_doc);                
 $approval_doc_link='https://canada.siaimmigration.com/assets/resume/'.$approval_doc;
//exit();
}else{
$approval_doc=$this->request->getPost('approval_doc_old');
$approval_doc_link='';

}

}



//courier_receipt_slip

 if($img2 = $this->request->getFile('courier_receipt_slip'))
        {
        //	echo"hih";
        	//exit();
            if ($img2->isValid() && ! $img2->hasMoved())
            {
                $courier_receipt_slip = $img2->getRandomName();

                $img2->move('./assets/resume', $courier_receipt_slip);                
 $approval_doc_link='https://canada.siaimmigration.com/assets/resume/'.$courier_receipt_slip;
//exit();
}else{
$courier_receipt_slip=$this->request->getPost('courier_receipt_slip_old');
$courier_receipt_slip_link='';

}

}

 if($img3 = $this->request->getFile('fee_receipt'))
        {
        //	echo"hih";
        	//exit();
            if ($img3->isValid() && ! $img3->hasMoved())
            {
                $fee_receipt = $img3->getRandomName();

                $img3->move('./assets/resume', $fee_receipt);                
 $fee_receipt_link='https://canada.siaimmigration.com/assets/resume/'.$fee_receipt;
//exit();
}else{
$fee_receipt=$this->request->getPost('fee_receipt_old');
$fee_receipt_link='';

}

}

if($sub_confim1 = $this->request->getFile('sub_confim'))
        {
        //	echo"hih";
        	//exit();
            if ($sub_confim1->isValid() && ! $sub_confim1->hasMoved())
            {
                $sub_confim = $sub_confim1->getRandomName();

                $sub_confim1->move('./assets/resume', $sub_confim);                
 $sub_confim_link='https://canada.siaimmigration.com/assets/resume/'.$sub_confim;
//exit();
}else{
$sub_confim=$this->request->getPost('sub_confim_old');
$sub_confim_link='';

}

}



if($refusal_letter1 = $this->request->getFile('refusal_letter'))
        {
        //	echo"hih";
        	//exit();
            if ($refusal_letter1->isValid() && ! $refusal_letter1->hasMoved())
            {
                $refusal_letter = $refusal_letter1->getRandomName();

                $refusal_letter1->move('./assets/resume', $refusal_letter);                
 $refusal_letter_link='https://canada.siaimmigration.com/assets/resume/'.$refusal_letter;
//exit();
}else{
$refusal_letter=$this->request->getPost('sub_confim_old');
$refusal_letter_link='';

}

}


if($approval_letter1 = $this->request->getFile('refusal_letter'))
        {
        //	echo"hih";
        	//exit();
            if ($approval_letter1->isValid() && ! $approval_letter1->hasMoved())
            {
                $approval_letter = $approval_letter1->getRandomName();

                $approval_letter1->move('./assets/resume', $approval_letter);                
 $refusal_letter_link='https://canada.siaimmigration.com/assets/resume/'.$approval_letter;
//exit();
}else{
$approval_letter=$this->request->getPost('approval_letter_old');
$approval_letter_link='';

}

}


//echo $newName;
//exit();

	$voice_mm=$this->request->getPost('news_image1');

	if($voice_mm==""){
		$voice=$this->request->getPost('news_image1_old');


	}
		else{
			$vom = new Voice_msg_model();
 			$dd=date('Y-m-d H:i:s' );
			$insert=$vom->insert([
				'client_application_id'=>$id,
				'voice_msg'=>$this->request->getPost('news_image1'),
				'insert_on' => $dd	
				]);
	$voice=$this->request->getPost('news_image1');

		}
	$data = [
	
	'voice_msg'=>$voice,
    
    'assign_to'=>$this->request->getPost('assign_to'),
     'application_status'=>$this->request->getPost('application_status'),


    'app_recv'=>$this->request->getPost('app_recv'),
     'exp_date_to_apply'=>$this->request->getPost('exp_date_to_apply'),
    //'study_permit_exp'=>$this->request->getPost('study_permit_exp'),
    'application_status_update'=>date('Y-m-d' ),  


   'app_sub_date'=>$this->request->getPost('app_sub_date'),
   'fee'=>$this->request->getPost('fee'),	
	'mode_client_payment'=>$this->request->getPost('mode_client_payment'),	
	'confirm_with'=>$this->request->getPost('confirm_with'),	
	'date_of_payment_recive'=>$this->request->getPost('date_of_payment_recive'),	
	'amount'=>$this->request->getPost('amount'),	
	'client_card_note'=>$this->request->getPost('client_card_note'),

	'application_number'=>$this->request->getPost('app_number'),
	'add_imm_doc_rec'=>$this->request->getPost('add_imm_doc_rec'),
   'free_text'=>$this->request->getPost('free_text'),

	'job_noc'=>$fee_receipt,	
	'sub_confim'=>$sub_confim,

	
	'refusal_date'=>$this->request->getPost('refusal_date'),	
	'refusal_letter'=>$refusal_letter,


	'date_work_permit'=>$this->request->getPost('date_work_permit'),	
	'approval_letter'=>$approval_letter,
	'approve_note'=>$this->request->getPost('approve_note'),


    'gc_username'=>$this->request->getPost('gc_username'),
    'gc_password'=>$this->request->getPost('gc_password'),

     'CRS_score'=>$this->request->getPost('CRS_score'),


	
	 'update_on'=>date( 'Y-m-d H:i:s' )
];

// Invitation Received: save the submission dates only for this status, so other statuses keep them
if($this->request->getPost('application_status')=='596'){
	$data['invitation_date_tantative']=$this->request->getPost('invitation_date_tantative');
	$data['invitation_date_final']=$this->request->getPost('invitation_date_final');
}
$cam = new Client_application_model(); 
$updatee=$cam->update($id, $data);
if($updatee){

    ///account start
  
$app_detail = new Client_application_model(); 
 $data['app_detail'] = $app_detail->get_detail($id);

$app_id= $data['app_detail'][0]['id'];
$app_sid= $data['app_detail'][0]['siaportalid'];
$app_ct= $data['app_detail'][0]['category'];
$app_ty= $data['app_detail'][0]['type'];
$app_st= $data['app_detail'][0]['application_status'];


  $ACC = new Account_model(); 
    //$data['team'] = $Team->getpost();
    $data['acc'] = $ACC->get_account($app_sid,$app_ct,$app_ty);

   // print_r($data['acc'] );
   // exit();

       


    if(!empty($data['acc'])){


$idd =$data['acc']['0']['id'];
     
  $data = [
  'app_id'=>$app_id,
   'siaportal_id'=>$app_sid,
  'category'=>$app_ct,
  'type'=>$app_ty,
  'application_status'=>$app_st,

  'retainer_app'=>$this->request->getPost('retainer_app'),
  'govt_fee'=>$this->request->getPost('govt_fee'),

  'pay_plan'=>$this->request->getPost('pay_plan'),
  'est_app'=>$this->request->getPost('est_app'),
  'est_num'=>$this->request->getPost('est_num'),
  'tolat_pay_plan'=>$this->request->getPost('tolat_pay_plan'),
  'tolat_pay_amount'=>$this->request->getPost('tolat_pay_amount'),
  'pay_one'=>$this->request->getPost('pay_one'),
  'pay_one_note'=>$this->request->getPost('pay_one_note'),
  'pay_one_amount'=>$this->request->getPost('pay_one_amount'),
  'pay_two'=>$this->request->getPost('pay_two'),
  'pay_two_note'=>$this->request->getPost('pay_two_note'),
  'pay_two_amount'=>$this->request->getPost('pay_two_amount'),
  'pay_three'=>$this->request->getPost('pay_three'),
  'pay_three_note'=>$this->request->getPost('pay_three_note'),
  'pay_three_amount'=>$this->request->getPost('pay_three_amount'),
  'pay_four'=>$this->request->getPost('pay_four'),
  'pay_four_note'=>$this->request->getPost('pay_four_note'),
  'pay_four_amount'=>$this->request->getPost('pay_four_amount'),
  'pay_five'=>$this->request->getPost('pay_five'),
  'pay_five_note'=>$this->request->getPost('pay_five_note'),
  'pay_five_amount'=>$this->request->getPost('pay_five_amount'),
  'pay_sex'=>$this->request->getPost('pay_sex'),
  'pay_sex_note'=>$this->request->getPost('pay_sex_note'),
  'pay_six_amount'=>$this->request->getPost('pay_six_amount'),



  
  'update_on'=>date( 'Y-m-d H:i:s' )
];

$ACO = new Account_model(); 
$updatee=$ACO->update($idd, $data);

     
    }else{
      $ACC = new Account_model(); 

$insert= $ACC->insert([

   'app_id'=>$app_id,

  'siaportal_id'=>$app_sid,
  'category'=>$app_ct,
  'type'=>$app_ty,
  'application_status'=>$app_st,

  'retainer_app'=>$this->request->getPost('retainer_app'),
  'govt_fee'=>$this->request->getPost('govt_fee'),


  'pay_plan'=>$this->request->getPost('pay_plan'),
  'est_app'=>$this->request->getPost('est_app'),
  'est_num'=>$this->request->getPost('est_num'),
  'tolat_pay_plan'=>$this->request->getPost('tolat_pay_plan'),
  'tolat_pay_amount'=>$this->request->getPost('tolat_pay_amount'),
  'pay_one'=>$this->request->getPost('pay_one'),
  'pay_one_note'=>$this->request->getPost('pay_one_note'),
  'pay_one_amount'=>$this->request->getPost('pay_one_amount'),
  'pay_two'=>$this->request->getPost('pay_two'),
  'pay_two_note'=>$this->request->getPost('pay_two_note'),
  'pay_two_amount'=>$this->request->getPost('pay_two_amount'),
  'pay_three'=>$this->request->getPost('pay_three'),
  'pay_three_note'=>$this->request->getPost('pay_three_note'),
  'pay_three_amount'=>$this->request->getPost('pay_three_amount'),
  'pay_four'=>$this->request->getPost('pay_four'),
  'pay_four_note'=>$this->request->getPost('pay_four_note'),
  'pay_four_amount'=>$this->request->getPost('pay_four_amount'),
  'pay_five'=>$this->request->getPost('pay_five'),
  'pay_five_note'=>$this->request->getPost('pay_five_note'),
  'pay_five_amount'=>$this->request->getPost('pay_five_amount'),
  'pay_six'=>$this->request->getPost('pay_six'),
  'pay_sex_note'=>$this->request->getPost('pay_sex_note'),
  'pay_six_amount'=>$this->request->getPost('pay_six_amount'),
  

  
  'insert_on' => date( 'Y-m-d H:i:s' )
  
]);

 $siaaa = $insert;

    }
  ///account end

$stt=$this->request->getPost('application_status');
// Statuses with no mail block below: mail picked by status name (status_change_mail_helper)
if(in_array($stt, array('17'))) {
status_change_mail($id,$stt,$this->request);
}
if($stt=='596') {
invitation_received_status_mail($id,$this->request->getPost('assign_to'),$this->request->getPost('invitation_date_tantative'),$this->request->getPost('invitation_date_final'));
}
if($stt=='18') {


		$CC = new Client_application_model(); 
		//$data['team'] = $Team->getpost();
		$data['sia_app'] = $CC->where('id',$id)
                   ->findAll();
$ssid= $data['sia_app']['0']['siaportalid'] ?? '';

	$PM = new Prospect_model(); 
		//$data['team'] = $Team->getpost();
		$data['pm'] = $PM->where('id',$ssid)
                   ->findAll();
                        $name= $data['pm']['0']['heading'] ?? '';
                         $cmobile= $data['pm']['0']['number'] ?? '';
                          $email= $data['pm']['0']['email'] ?? '';

                         $iggd= $data['pm']['0']['id'] ?? '';
                        $email= $data['pm']['0']['email'] ?? '';
                        $cmobile= $data['pm']['0']['number'] ?? '';
//$exp_date_to_apply = $this->request->getPost('exp_date_to_apply');
    $assign_to = $this->request->getPost('assign_to');

                         $TM = new Team_model(); 
		//$data['team'] = $Team->getpost();
		$data['tm'] = $TM->where('id',$assign_to)
                   ->findAll();
                        $fname= $data['tm']['0']['firstname'] ?? '';

                         $tmobile= $data['tm']['0']['mobile_no'] ?? '';
                         //$iggd= $data['pm']['0']['id'];
                      //exit();

 	

	assign_team_member_to_team($iggd,$name,$fname);


$message1="Assigned Team Member  id-".$iggd." Name-".$fname."";


//$phone = array('17789887731','17782281017','17782575507','17782575508','17789527144','17786867870');
//$phone = array('919653364499');
$phone = array('12368661740');

send_sms($message1,$phone);
assign_team_member($name,$fname,$tmobile,$cmobile,$email);

 }



 else if($stt=='15') {


		$CC = new Client_application_model(); 
		//$data['team'] = $Team->getpost();
		$data['sia_app'] = $CC->where('id',$id)
                   ->findAll();
$ssid= $data['sia_app']['0']['siaportalid'] ?? '';

	$PM = new Prospect_model(); 
		//$data['team'] = $Team->getpost();
		$data['pm'] = $PM->where('id',$ssid)
                   ->findAll();
                        $name= $data['pm']['0']['heading'] ?? '';
                         $cmobile= $data['pm']['0']['number'] ?? '';
                          $email= $data['pm']['0']['email'] ?? '';

                         $iggd= $data['pm']['0']['id'] ?? '';
                        $email= $data['pm']['0']['email'] ?? '';
                        $cmobile= $data['pm']['0']['number'] ?? '';
$exp_date_to_apply = $this->request->getPost('exp_date_to_apply');
$app_recv = $this->request->getPost('app_recv');
//$study_permit_exp = $this->request->getPost('study_permit_exp');
    $assign_to = $this->request->getPost('assign_to');

                         $TM = new Team_model(); 
		//$data['team'] = $Team->getpost();
		$data['tm'] = $TM->where('id',$assign_to)
                   ->findAll();
                        $fname= $data['tm']['0']['firstname'] ?? '';

                         $tmobile= $data['tm']['0']['mobile_no'] ?? '';
                         //$iggd= $data['pm']['0']['id'];
                      //exit();

 	

	profile_in_process_team_mail($iggd,$name,$app_recv,$exp_date_to_apply);


$message1="Profile in Process id-".$iggd." Name-".$name."";


//$phone = array('17789887731','17782281017','17782575507','17782575508','17789527144','17786867870');
$phone = array('12368661740');
send_sms($message1,$phone);



profile_in_process_client_mail_sms($name,$fname,$tmobile,$cmobile,$email);

 }

else if($stt=='19') {

  //wrong hai 


    $CC = new Client_application_model(); 
    //$data['team'] = $Team->getpost();
    $data['sia_app'] = $CC->where('id',$id)
                   ->findAll();
$ssid= $data['sia_app']['0']['siaportalid'] ?? '';

  $PM = new Prospect_model(); 
    //$data['team'] = $Team->getpost();
    $data['pm'] = $PM->where('id',$ssid)
                   ->findAll();
                        $name= $data['pm']['0']['heading'] ?? '';
                         $cmobile= $data['pm']['0']['number'] ?? '';
                          $email= $data['pm']['0']['email'] ?? '';

                         $iggd= $data['pm']['0']['id'] ?? '';
                        $email= $data['pm']['0']['email'] ?? '';
                        $cmobile= $data['pm']['0']['number'] ?? '';
$exp_date_to_apply = $this->request->getPost('exp_date_to_apply');
$app_recv = $this->request->getPost('app_recv');
//$study_permit_exp = $this->request->getPost('study_permit_exp');
    $assign_to = $this->request->getPost('assign_to');

                         $TM = new Team_model(); 
    //$data['team'] = $Team->getpost();
    $data['tm'] = $TM->where('id',$assign_to)
                   ->findAll();
                        $fname= $data['tm']['0']['firstname'] ?? '';

                         $tmobile= $data['tm']['0']['mobile_no'] ?? '';
                         //$iggd= $data['pm']['0']['id'];
                      //exit();

  

  profile_in_process_team_mail($iggd,$name,$app_recv,$exp_date_to_apply);


$message1="Profile in Process id-".$iggd." Name-".$name."";


//$phone = array('17789887731','17782281017','17782575507','17782575508','17789527144','17786867870');
$phone = array('12368661740');
send_sms($message1,$phone);



profile_in_process_client_mail_sms($name,$fname,$tmobile,$cmobile,$email);

 }


if($stt=='16') {


    $CC = new Client_application_model(); 
    //$data['team'] = $Team->getpost();
    $data['sia_app'] = $CC->where('id',$id)
                   ->findAll();
$ssid= $data['sia_app']['0']['siaportalid'] ?? '';

  $PM = new Prospect_model(); 
    //$data['team'] = $Team->getpost();
    $data['pm'] = $PM->where('id',$ssid)
                   ->findAll();
                        $name= $data['pm']['0']['heading'] ?? '';                       
            $cmobile= $data['pm']['0']['number'] ?? '';
            $email= $data['pm']['0']['email'] ?? '';

                         $iggd= $data['pm']['0']['id'] ?? '';
                        $email= $data['pm']['0']['email'] ?? '';
                        $cmobile= $data['pm']['0']['number'] ?? '';
$exp_date_to_apply = $this->request->getPost('exp_date_to_apply_exp');
    $assign_to = $this->request->getPost('assign_to_exp');

                         $TM = new Team_model(); 
    //$data['team'] = $Team->getpost();
    $data['tm'] = $TM->where('id',$assign_to)
                   ->findAll();
                        $fname= $data['tm']['0']['firstname'] ?? '';
                          $tmobile= $data['tm']['0']['mobile_no'] ?? '';
                         //$iggd= $data['pm']['0']['id'];
                      //exit();

  $date_of_creation=$this->request->getPost('date_of_creation_exp');
  $job_noc=$this->request->getPost('job_noc_exp');
  $application_number=$this->request->getPost('app_number_exp');
  //$reg_score= $this->request->getPost('reg_score_exp'); 
  //$log_in_info_pnp = $this->request->getPost('log_in_info_exp');  
  $upload_doc =$newName;

  $From="Sia Immigration";
           $ee = session()->get('email');
           $emaill=$ee;

          $subject  = "Profile Created id-".$iggd." Name-".$name."";
          //$subject  = "Profile in Process"; 
          //$subject  = "Lended  Application Fee";            
          $headers  = "MIME-Version: 1.0\r\n";
          $headers .= "Content-type: text/html; charset=iso-8859-1\r\n";          
       //   $headers.="From: \"".$From."\"<".$emaill."> \r\n";
           $headers .= 'From:  ' . $From . ' <' . $emaill .'>' . " \r\n" .
            'Reply-To: '.  $emaill . "\r\n" .
            'X-Mailer: PHP/' . phpversion();
          $message =' Hi Team <br>';
          $message .= 'Profile Created<br>';
          $message .= 'Date : ' .date('d/m/Y').'<br>';
          $message .= 'Date of Creation : ' .$date_of_creation.'<br>';
          $message .= 'Application Number : ' .$application_number.'<br>';  
         // $message .= 'Registration Score : ' .$reg_score.'<br>'; 
         // $message .= 'Log In Info PNP : ' .$log_in_info_pnp.'<br>';  
          $message .= 'Job NOC : ' .$job_noc.'<br>';
          $message .= 'Document :-: https://canada.siaimmigration.com/assets/resume/'.$newName.'<br>';  

  
  @mail('office@siaimmigration.com,kam@siaimmigration.com,mkj@siaimmigration.com,no-reply@siaimmigration.com,Reach@siaimmigration.com,support@siaimmigration.com,care@siaimmigration.com',$subject,$message,$headers);


$message1="Hi Team Profile Created id-".$iggd." -Name-".$name." - Date of Creation-".$date_of_creation." ";


//$phone = array('17789887731','17782281017','17782575507','17782575508','17789527144','17786867870');
$phone = array('12368661740');
 $pcount= count($phone);
//exit();

send_sms($message1,$phone);
//$this->profile_created($name,$fname,$tmobile,$cmobile,$email);
profile_created_client_mail_sms($name,$fname,$tmobile,$cmobile,$email);

 }
///////




 

 
  if($stt=='20') {


		$CC = new Client_application_model(); 
		//$data['team'] = $Team->getpost();
		$data['sia_app'] = $CC->where('id',$id)
                   ->findAll();
$ssid= $data['sia_app']['0']['siaportalid'] ?? '';

	$PM = new Prospect_model(); 
		//$data['team'] = $Team->getpost();
		$data['pm'] = $PM->where('id',$ssid)
                   ->findAll();
                        $name= $data['pm']['0']['heading'] ?? '';
                         $iggd= $data['pm']['0']['id'] ?? '';
                         $email= $data['pm']['0']['email'] ?? '';
                         $cmobile=$data['pm']['0']['number'] ?? '';

$exp_date_to_apply = $this->request->getPost('exp_date_to_apply');
    $assign_to = $this->request->getPost('assign_to');

                         $TM = new Team_model(); 
		//$data['team'] = $Team->getpost();
		$data['tm'] = $TM->where('id',$assign_to)
                   ->findAll();
                        $fname= $data['tm']['0']['firstname'] ?? '';
                        $tmobile= $data['tm']['0']['mobile_no'] ?? '';
                         //$iggd= $data['pm']['0']['id'];
                      //exit();

 	$app_sub_date=$this->request->getPost('app_sub_date');	
	$fee =$this->request->getPost('fee');	
	$mode_client_payment= $this->request->getPost('mode_client_payment');	
	$confirm_with =$this->request->getPost('confirm_with');	
	$date_of_payment_recive= $this->request->getPost('date_of_payment_recive');	
	$amount = $this->request->getPost('amount');	
	$client_card_note = $this->request->getPost('client_card_note');	

	
	application_submitted_mail_team($iggd,$name,$fee,$app_sub_date,$mode_client_payment,$date_of_payment_recive,$confirm_with,$amount,$fee_receipt,$sub_confim);


$message1="Hi Team Application submitted-".$iggd." -Name-".$name." - Date Of Application Submitted-".$app_sub_date." ";


//$phone = array('17789887731','17782281017','17782575507','17782575508','17789527144','17786867870');
$phone = array('12368661740');
 $pcount= count($phone);
send_sms($message1,$phone);//exit();



application_submitted_mail_to_client($name,$fname,$tmobile,$cmobile,$email);

 }

 
 
 if($stt=='21') {


		$CC = new Client_application_model(); 
		//$data['team'] = $Team->getpost();
		$data['sia_app'] = $CC->where('id',$id)
                   ->findAll();
$ssid= $data['sia_app']['0']['siaportalid'] ?? '';

	$PM = new Prospect_model(); 
		//$data['team'] = $Team->getpost();
		$data['pm'] = $PM->where('id',$ssid)
                   ->findAll();
                        $name= $data['pm']['0']['heading'] ?? '';
                         $iggd= $data['pm']['0']['id'] ?? '';
                          $cmobile= $data['pm']['0']['number'] ?? '';
                           $email= $data['pm']['0']['email'] ?? '';
$exp_date_to_apply = $this->request->getPost('exp_date_to_apply');
    $assign_to = $this->request->getPost('assign_to');

                         $TM = new Team_model(); 
		//$data['team'] = $Team->getpost();
		$data['tm'] = $TM->where('id',$assign_to)
                   ->findAll();
                        $fname= $data['tm']['0']['firstname'] ?? '';
                        $tmobile= $data['tm']['0']['mobile_no'] ?? '';
                         //$iggd= $data['pm']['0']['id'];
                      //exit();

		$approve_note=$this->request->getPost('approve_note');
		$date_work_permit=$this->request->getPost('date_work_permit');
		

		approve_mail_team($iggd,$name,$approve_note,$date_work_permit,$approval_letter,$approve_note);
	

$message1="Hi Team Approved -".$iggd." -Name-".$name." note  -".$approve_note." ";

//$phone = array('17789887731','17782281017','17782575507','17782575508','17789527144','17786867870');
$phone = array('12368661740');
 $pcount= count($phone);
//exit();

send_sms($message1,$phone);


approve_mail_client($name,$fname,$cmobile,$email,$iggd);

 }
if($stt=='22') {


		$CC = new Client_application_model(); 
		//$data['team'] = $Team->getpost();
		$data['sia_app'] = $CC->where('id',$id)
                   ->findAll();
$ssid= $data['sia_app']['0']['siaportalid'] ?? '';

	$PM = new Prospect_model(); 
		//$data['team'] = $Team->getpost();
		$data['pm'] = $PM->where('id',$ssid)
                   ->findAll();
                        $name= $data['pm']['0']['heading'] ?? '';
                         $iggd= $data['pm']['0']['id'] ?? '';
                          $cmobile= $data['pm']['0']['number'] ?? '';
                           $email= $data['pm']['0']['email'] ?? '';
$exp_date_to_apply = $this->request->getPost('exp_date_to_apply');
    $assign_to = $this->request->getPost('assign_to');

                         $TM = new Team_model(); 
		//$data['team'] = $Team->getpost();
		$data['tm'] = $TM->where('id',$assign_to)
                   ->findAll();
                        $fname= $data['tm']['0']['firstname'] ?? '';
                        $tmobile= $data['tm']['0']['mobile_no'] ?? '';
                         //$iggd= $data['pm']['0']['id'];
                      //exit();

		$refused_note=$this->request->getPost('refused_note');
	
	refuse_mail_team($iggd,$name,$refused_note,$refusal_letter);


$message1="Hi Team Refused -".$iggd." -Name-".$name." note  -".$refused_note." ";


//$phone = array('17789887731','17782281017','17782575507','17782575508','17789527144','17786867870');
$phone = array('12368661740');
 send_sms($message1,$phone);

refused_mail_client($name,$fname,$cmobile,$email,$refusal_letter);

 }






$url = 'Siaportal/view_client';
					echo'
					<script>
					alert("Record update Successfuly")
					window.location.href = "'.base_url().'/'.$url.'";
					</script>
					';	
}
else{

$url = 'Siaportal/view_client';
					echo'
					<script>
					alert("Record Not update Successfuly")
					window.location.href = "'.base_url().'/'.$url.'";
					</script>
					';	

}
}





else{

 	$Team = new Team_model(); 
	//$data['team'] = $Team->getpost();
	$data['team'] = $Team->where('type','Employee')
                   ->findAll();

                   $cpm = new Client_application_model(); 
	//$data['team'] = $Team->getpost();
	$data['cpm'] = $cpm->getclient11($id);

                  $type_id = $data['cpm']['0']['type'];

               $app_status = $data['cpm']['0']['application_status'];



$vmm = new Voice_msg_model(); 
	//$data['team'] = $Team->getpost();
	$data['voice_msg'] = $vmm->where('client_application_id',$id)
                   ->findAll();

                  $Prospect = new Prospect_model(); 
	
	$data['profile'] = $Prospect->where('id',$sid)
                   ->findAll();



                   $cdm = new Client_document_model(); 
	//$data['team'] = $Team->getpost();
	$data['doc'] = $cdm->where('application_id',$id)
						->where('upload_by','Client')
                   ->findAll();

$data['doc1'] = $cdm->where('application_id',$id)
						->where('upload_by','Sia')
                   ->findAll();

//echo "hi";
//exit();
               if($app_status=='35'){

$sm = new Status_model(); 
	//$data['team'] = $Team->getpost();

	$data['status'] = $sm->getpost_status($type_id);
	
	
}else{

$sm = new Status_model(); 
	//$data['team'] = $Team->getpost();

	$data['status'] = $sm->getpost_status35($type_id,$app_status);

}	
	
$data['cpml'] = $cpm->where('id',$id)
                   ->findAll();

                     $acc = new Account_model(); 
                   $data['acc'] = $acc->where('app_id',$id)
                   ->findAll();


		return view('admin/canadian_exp_class/edit_canadian_exp_class',$data);
}
}
///-------------------

//////////new start
public function edit_canadian_exp_class_new($category,$id,$sid){


if ($this->request->is('post')){
	// PHP 8: these were not always set in this function -> "Undefined variable" -> Whoops page
	$fee_receipt = null; $sub_confim = null; $int_req_upload = null; $int_sub_to_ircc = null; $refusal_letter = null; $approval_letter = null;
	$assign_to = $this->request->getPost('assign_to');
	$invitation_date_final = $this->request->getPost('invitation_date_final');



	 if($img = $this->request->getFile('upload_doc'))
        {
        
            if ($img->isValid() && ! $img->hasMoved())
            {
                $newName = $img->getRandomName();

                $img->move('./assets/resume', $newName);                
 $link='https://canada.siaimmigration.com/assets/resume/'.$newName;
}else{
$newName=$this->request->getPost('upload_doc_old');
$link='';

}

}

 if($img1 = $this->request->getFile('approval_doc'))
        {
        //	echo"hih";
        	//exit();
            if ($img1->isValid() && ! $img1->hasMoved())
            {
                $approval_doc = $img1->getRandomName();

                $img1->move('./assets/resume', $approval_doc);                
 $approval_doc_link='https://canada.siaimmigration.com/assets/resume/'.$approval_doc;
//exit();
}else{
$approval_doc=$this->request->getPost('approval_doc_old');
$approval_doc_link='';

}

}



//courier_receipt_slip

 if($img2 = $this->request->getFile('courier_receipt_slip'))
        {
        //	echo"hih";
        	//exit();
            if ($img2->isValid() && ! $img2->hasMoved())
            {
                $courier_receipt_slip = $img2->getRandomName();

                $img2->move('./assets/resume', $courier_receipt_slip);                
 $approval_doc_link='https://canada.siaimmigration.com/assets/resume/'.$courier_receipt_slip;
//exit();
}else{
$courier_receipt_slip=$this->request->getPost('courier_receipt_slip_old');
$courier_receipt_slip_link='';

}

}

 if($img3 = $this->request->getFile('fee_receipt'))
        {
        //	echo"hih";
        	//exit();
            if ($img3->isValid() && ! $img3->hasMoved())
            {
                $fee_receipt = $img3->getRandomName();

                $img3->move('./assets/resume', $fee_receipt);                
 $fee_receipt_link='https://canada.siaimmigration.com/assets/resume/'.$fee_receipt;
//exit();
}else{
$fee_receipt=$this->request->getPost('fee_receipt_old');
$fee_receipt_link='';

}

}

if($sub_confim1 = $this->request->getFile('sub_confim'))
        {
        //	echo"hih";
        	//exit();
            if ($sub_confim1->isValid() && ! $sub_confim1->hasMoved())
            {
                $sub_confim = $sub_confim1->getRandomName();

                $sub_confim1->move('./assets/resume', $sub_confim);                
 $sub_confim_link='https://canada.siaimmigration.com/assets/resume/'.$sub_confim;
//exit();
}else{
$sub_confim=$this->request->getPost('sub_confim_old');
$sub_confim_link='';

}

}



if($refusal_letter1 = $this->request->getFile('refusal_letter'))
        {
        //	echo"hih";
        	//exit();
            if ($refusal_letter1->isValid() && ! $refusal_letter1->hasMoved())
            {
                $refusal_letter = $refusal_letter1->getRandomName();

                $refusal_letter1->move('./assets/resume', $refusal_letter);                
 $refusal_letter_link='https://canada.siaimmigration.com/assets/resume/'.$refusal_letter;
//exit();
}else{
$refusal_letter=$this->request->getPost('sub_confim_old');
$refusal_letter_link='';

}

}


if($approval_letter1 = $this->request->getFile('refusal_letter'))
        {
        //	echo"hih";
        	//exit();
            if ($approval_letter1->isValid() && ! $approval_letter1->hasMoved())
            {
                $approval_letter = $approval_letter1->getRandomName();

                $approval_letter1->move('./assets/resume', $approval_letter);                
 $refusal_letter_link='https://canada.siaimmigration.com/assets/resume/'.$approval_letter;
//exit();
}else{
$approval_letter=$this->request->getPost('approval_letter_old');
$approval_letter_link='';

}

}


//echo $newName;
//exit();

	$voice_mm=$this->request->getPost('news_image1');

	if($voice_mm==""){
		$voice=$this->request->getPost('news_image1_old');


	}
		else{
			$vom = new Voice_msg_model();
 			$dd=date('Y-m-d H:i:s' );
			$insert=$vom->insert([
				'client_application_id'=>$id,
				'voice_msg'=>$this->request->getPost('news_image1'),
				'insert_on' => $dd	
				]);
	$voice=$this->request->getPost('news_image1');

		}
	$data = [
	
	'voice_msg'=>$voice,
    
    'assign_to'=>$this->request->getPost('assign_to'),
     'application_status'=>$this->request->getPost('application_status'),


    'app_recv'=>$this->request->getPost('app_recv'),
     'exp_date_to_apply'=>$this->request->getPost('exp_date_to_apply'),
    //'study_permit_exp'=>$this->request->getPost('study_permit_exp'),
    'application_status_update'=>date('Y-m-d' ),  


   'app_sub_date'=>$this->request->getPost('app_sub_date'),
   'fee'=>$this->request->getPost('fee'),	
	'mode_client_payment'=>$this->request->getPost('mode_client_payment'),	
	'confirm_with'=>$this->request->getPost('confirm_with'),	
	'date_of_payment_recive'=>$this->request->getPost('date_of_payment_recive'),	
	'amount'=>$this->request->getPost('amount'),	
	'client_card_note'=>$this->request->getPost('client_card_note'),

	'application_number'=>$this->request->getPost('app_number'),
	'add_imm_doc_rec'=>$this->request->getPost('add_imm_doc_rec'),
   'free_text'=>$this->request->getPost('free_text'),

	'job_noc'=>$fee_receipt,	
	'sub_confim'=>$sub_confim,

	
	'refusal_date'=>$this->request->getPost('refusal_date'),	
	'refusal_letter'=>$refusal_letter,


	'date_work_permit'=>$this->request->getPost('date_work_permit'),	
	'approval_letter'=>$approval_letter,
	'approve_note'=>$this->request->getPost('approve_note'),


    'gc_username'=>$this->request->getPost('gc_username'),
    'gc_password'=>$this->request->getPost('gc_password'),

     'CRS_score'=>$this->request->getPost('CRS_score'),


	
	 'update_on'=>date( 'Y-m-d H:i:s' )
];

// Invitation Received: save the submission dates only for this status, so other statuses keep them
if($this->request->getPost('application_status')=='596'){
	$data['invitation_date_tantative']=$this->request->getPost('invitation_date_tantative');
	$data['invitation_date_final']=$this->request->getPost('invitation_date_final');
}
$cam = new Client_application_model(); 
$updatee=$cam->update($id, $data);
if($updatee){

  
$stt=$this->request->getPost('application_status');
// Statuses with no mail block below: mail picked by status name (status_change_mail_helper)
if(in_array($stt, array('17'))) {
status_change_mail($id,$stt,$this->request);
}
if($stt=='596') {
invitation_received_status_mail($id,$this->request->getPost('assign_to'),$this->request->getPost('invitation_date_tantative'),$this->request->getPost('invitation_date_final'));
}
if($stt=='18') {


		$CC = new Client_application_model(); 
		//$data['team'] = $Team->getpost();
		$data['sia_app'] = $CC->where('id',$id)
                   ->findAll();
$ssid= $data['sia_app']['0']['siaportalid'] ?? '';

	$PM = new Prospect_model(); 
		//$data['team'] = $Team->getpost();
		$data['pm'] = $PM->where('id',$ssid)
                   ->findAll();
                        $name= $data['pm']['0']['heading'] ?? '';
                         $cmobile= $data['pm']['0']['number'] ?? '';
                          $email= $data['pm']['0']['email'] ?? '';

                         $iggd= $data['pm']['0']['id'] ?? '';
                        $email= $data['pm']['0']['email'] ?? '';
                        $cmobile= $data['pm']['0']['number'] ?? '';
//$exp_date_to_apply = $this->request->getPost('exp_date_to_apply');
    $assign_to = $this->request->getPost('assign_to');

                         $TM = new Team_model(); 
		//$data['team'] = $Team->getpost();
		$data['tm'] = $TM->where('id',$assign_to)
                   ->findAll();
                        $fname= $data['tm']['0']['firstname'] ?? '';

                         $tmobile= $data['tm']['0']['mobile_no'] ?? '';
                         //$iggd= $data['pm']['0']['id'];
                      //exit();

 	

	assign_team_member_to_team($iggd,$name,$fname);


$message1="Assigned Team Member  id-".$iggd." Name-".$fname."";


//$phone = array('17789887731','17782281017','17782575507','17782575508','17789527144','17786867870');
//$phone = array('919653364499');
$phone = array('12368661740');

send_sms($message1,$phone);
assign_team_member($name,$fname,$tmobile,$cmobile,$email);

 }



 else if($stt=='15') {


		$CC = new Client_application_model(); 
		//$data['team'] = $Team->getpost();
		$data['sia_app'] = $CC->where('id',$id)
                   ->findAll();
$ssid= $data['sia_app']['0']['siaportalid'] ?? '';

	$PM = new Prospect_model(); 
		//$data['team'] = $Team->getpost();
		$data['pm'] = $PM->where('id',$ssid)
                   ->findAll();
                        $name= $data['pm']['0']['heading'] ?? '';
                         $cmobile= $data['pm']['0']['number'] ?? '';
                          $email= $data['pm']['0']['email'] ?? '';

                         $iggd= $data['pm']['0']['id'] ?? '';
                        $email= $data['pm']['0']['email'] ?? '';
                        $cmobile= $data['pm']['0']['number'] ?? '';
$exp_date_to_apply = $this->request->getPost('exp_date_to_apply');
$app_recv = $this->request->getPost('app_recv');
//$study_permit_exp = $this->request->getPost('study_permit_exp');
    $assign_to = $this->request->getPost('assign_to');

                         $TM = new Team_model(); 
		//$data['team'] = $Team->getpost();
		$data['tm'] = $TM->where('id',$assign_to)
                   ->findAll();
                        $fname= $data['tm']['0']['firstname'] ?? '';

                         $tmobile= $data['tm']['0']['mobile_no'] ?? '';
                         //$iggd= $data['pm']['0']['id'];
                      //exit();

 	

	profile_in_process_team_mail($iggd,$name,$app_recv,$exp_date_to_apply);


$message1="Profile in Process id-".$iggd." Name-".$name."";


//$phone = array('17789887731','17782281017','17782575507','17782575508','17789527144','17786867870');
$phone = array('12368661740');
send_sms($message1,$phone);



profile_in_process_client_mail_sms($name,$fname,$tmobile,$cmobile,$email);

 }

else if($stt=='19') {

  //wrong hai 


    $CC = new Client_application_model(); 
    //$data['team'] = $Team->getpost();
    $data['sia_app'] = $CC->where('id',$id)
                   ->findAll();
$ssid= $data['sia_app']['0']['siaportalid'] ?? '';

  $PM = new Prospect_model(); 
    //$data['team'] = $Team->getpost();
    $data['pm'] = $PM->where('id',$ssid)
                   ->findAll();
                        $name= $data['pm']['0']['heading'] ?? '';
                         $cmobile= $data['pm']['0']['number'] ?? '';
                          $email= $data['pm']['0']['email'] ?? '';

                         $iggd= $data['pm']['0']['id'] ?? '';
                        $email= $data['pm']['0']['email'] ?? '';
                        $cmobile= $data['pm']['0']['number'] ?? '';
$exp_date_to_apply = $this->request->getPost('exp_date_to_apply');
$app_recv = $this->request->getPost('app_recv');
//$study_permit_exp = $this->request->getPost('study_permit_exp');
    $assign_to = $this->request->getPost('assign_to');

                         $TM = new Team_model(); 
    //$data['team'] = $Team->getpost();
    $data['tm'] = $TM->where('id',$assign_to)
                   ->findAll();
                        $fname= $data['tm']['0']['firstname'] ?? '';

                         $tmobile= $data['tm']['0']['mobile_no'] ?? '';
                         //$iggd= $data['pm']['0']['id'];
                      //exit();

  

  profile_in_process_team_mail($iggd,$name,$app_recv,$exp_date_to_apply);


$message1="Profile in Process id-".$iggd." Name-".$name."";


//$phone = array('17789887731','17782281017','17782575507','17782575508','17789527144','17786867870');
$phone = array('12368661740');
send_sms($message1,$phone);



profile_in_process_client_mail_sms($name,$fname,$tmobile,$cmobile,$email);

 }


if($stt=='16') {


    $CC = new Client_application_model(); 
    //$data['team'] = $Team->getpost();
    $data['sia_app'] = $CC->where('id',$id)
                   ->findAll();
$ssid= $data['sia_app']['0']['siaportalid'] ?? '';

  $PM = new Prospect_model(); 
    //$data['team'] = $Team->getpost();
    $data['pm'] = $PM->where('id',$ssid)
                   ->findAll();
                        $name= $data['pm']['0']['heading'] ?? '';                       
            $cmobile= $data['pm']['0']['number'] ?? '';
            $email= $data['pm']['0']['email'] ?? '';

                         $iggd= $data['pm']['0']['id'] ?? '';
                        $email= $data['pm']['0']['email'] ?? '';
                        $cmobile= $data['pm']['0']['number'] ?? '';
$exp_date_to_apply = $this->request->getPost('exp_date_to_apply_exp');
    $assign_to = $this->request->getPost('assign_to_exp');

                         $TM = new Team_model(); 
    //$data['team'] = $Team->getpost();
    $data['tm'] = $TM->where('id',$assign_to)
                   ->findAll();
                        $fname= $data['tm']['0']['firstname'] ?? '';
                          $tmobile= $data['tm']['0']['mobile_no'] ?? '';
                         //$iggd= $data['pm']['0']['id'];
                      //exit();

  $date_of_creation=$this->request->getPost('date_of_creation_exp');
  $job_noc=$this->request->getPost('job_noc_exp');
  $application_number=$this->request->getPost('app_number_exp');
  //$reg_score= $this->request->getPost('reg_score_exp'); 
  //$log_in_info_pnp = $this->request->getPost('log_in_info_exp');  
  $upload_doc =$newName;

  $From="Sia Immigration";
           $ee = session()->get('email');
           $emaill=$ee;

          $subject  = "Profile Created id-".$iggd." Name-".$name."";
          //$subject  = "Profile in Process"; 
          //$subject  = "Lended  Application Fee";            
          $headers  = "MIME-Version: 1.0\r\n";
          $headers .= "Content-type: text/html; charset=iso-8859-1\r\n";          
       //   $headers.="From: \"".$From."\"<".$emaill."> \r\n";
           $headers .= 'From:  ' . $From . ' <' . $emaill .'>' . " \r\n" .
            'Reply-To: '.  $emaill . "\r\n" .
            'X-Mailer: PHP/' . phpversion();
          $message =' Hi Team <br>';
          $message .= 'Profile Created<br>';
          $message .= 'Date : ' .date('d/m/Y').'<br>';
          $message .= 'Date of Creation : ' .$date_of_creation.'<br>';
          $message .= 'Application Number : ' .$application_number.'<br>';  
         // $message .= 'Registration Score : ' .$reg_score.'<br>'; 
         // $message .= 'Log In Info PNP : ' .$log_in_info_pnp.'<br>';  
          $message .= 'Job NOC : ' .$job_noc.'<br>';
          $message .= 'Document :-: https://canada.siaimmigration.com/assets/resume/'.$newName.'<br>';  

  
  @mail('office@siaimmigration.com,kam@siaimmigration.com,mkj@siaimmigration.com,no-reply@siaimmigration.com,Reach@siaimmigration.com,support@siaimmigration.com,care@siaimmigration.com',$subject,$message,$headers);


$message1="Hi Team Profile Created id-".$iggd." -Name-".$name." - Date of Creation-".$date_of_creation." ";


//$phone = array('17789887731','17782281017','17782575507','17782575508','17789527144','17786867870');
$phone = array('12368661740');
 $pcount= count($phone);
//exit();

send_sms($message1,$phone);
//$this->profile_created($name,$fname,$tmobile,$cmobile,$email);
profile_created_client_mail_sms($name,$fname,$tmobile,$cmobile,$email);

 }
///////




 

 
  if($stt=='20') {


		$CC = new Client_application_model(); 
		//$data['team'] = $Team->getpost();
		$data['sia_app'] = $CC->where('id',$id)
                   ->findAll();
$ssid= $data['sia_app']['0']['siaportalid'] ?? '';

	$PM = new Prospect_model(); 
		//$data['team'] = $Team->getpost();
		$data['pm'] = $PM->where('id',$ssid)
                   ->findAll();
                        $name= $data['pm']['0']['heading'] ?? '';
                         $iggd= $data['pm']['0']['id'] ?? '';
                         $email= $data['pm']['0']['email'] ?? '';
                         $cmobile=$data['pm']['0']['number'] ?? '';

$exp_date_to_apply = $this->request->getPost('exp_date_to_apply');
    $assign_to = $this->request->getPost('assign_to');

                         $TM = new Team_model(); 
		//$data['team'] = $Team->getpost();
		$data['tm'] = $TM->where('id',$assign_to)
                   ->findAll();
                        $fname= $data['tm']['0']['firstname'] ?? '';
                        $tmobile= $data['tm']['0']['mobile_no'] ?? '';
                         //$iggd= $data['pm']['0']['id'];
                      //exit();

 	$app_sub_date=$this->request->getPost('app_sub_date');	
	$fee =$this->request->getPost('fee');	
	$mode_client_payment= $this->request->getPost('mode_client_payment');	
	$confirm_with =$this->request->getPost('confirm_with');	
	$date_of_payment_recive= $this->request->getPost('date_of_payment_recive');	
	$amount = $this->request->getPost('amount');	
	$client_card_note = $this->request->getPost('client_card_note');	

	
	application_submitted_mail_team($iggd,$name,$fee,$app_sub_date,$mode_client_payment,$date_of_payment_recive,$confirm_with,$amount,$fee_receipt,$sub_confim);


$message1="Hi Team Application submitted-".$iggd." -Name-".$name." - Date Of Application Submitted-".$app_sub_date." ";


//$phone = array('17789887731','17782281017','17782575507','17782575508','17789527144','17786867870');
$phone = array('12368661740');
 $pcount= count($phone);
send_sms($message1,$phone);//exit();



application_submitted_mail_to_client($name,$fname,$tmobile,$cmobile,$email);

 }

 
 
 if($stt=='21') {


		$CC = new Client_application_model(); 
		//$data['team'] = $Team->getpost();
		$data['sia_app'] = $CC->where('id',$id)
                   ->findAll();
$ssid= $data['sia_app']['0']['siaportalid'] ?? '';

	$PM = new Prospect_model(); 
		//$data['team'] = $Team->getpost();
		$data['pm'] = $PM->where('id',$ssid)
                   ->findAll();
                        $name= $data['pm']['0']['heading'] ?? '';
                         $iggd= $data['pm']['0']['id'] ?? '';
                          $cmobile= $data['pm']['0']['number'] ?? '';
                           $email= $data['pm']['0']['email'] ?? '';
$exp_date_to_apply = $this->request->getPost('exp_date_to_apply');
    $assign_to = $this->request->getPost('assign_to');

                         $TM = new Team_model(); 
		//$data['team'] = $Team->getpost();
		$data['tm'] = $TM->where('id',$assign_to)
                   ->findAll();
                        $fname= $data['tm']['0']['firstname'] ?? '';
                        $tmobile= $data['tm']['0']['mobile_no'] ?? '';
                         //$iggd= $data['pm']['0']['id'];
                      //exit();

		$approve_note=$this->request->getPost('approve_note');
		$date_work_permit=$this->request->getPost('date_work_permit');
		

		approve_mail_team($iggd,$name,$approve_note,$date_work_permit,$approval_letter,$approve_note);
	

$message1="Hi Team Approved -".$iggd." -Name-".$name." note  -".$approve_note." ";

//$phone = array('17789887731','17782281017','17782575507','17782575508','17789527144','17786867870');
$phone = array('12368661740');
 $pcount= count($phone);
//exit();

send_sms($message1,$phone);


approve_mail_client($name,$fname,$cmobile,$email,$iggd);

 }
if($stt=='22') {


		$CC = new Client_application_model(); 
		//$data['team'] = $Team->getpost();
		$data['sia_app'] = $CC->where('id',$id)
                   ->findAll();
$ssid= $data['sia_app']['0']['siaportalid'] ?? '';

	$PM = new Prospect_model(); 
		//$data['team'] = $Team->getpost();
		$data['pm'] = $PM->where('id',$ssid)
                   ->findAll();
                        $name= $data['pm']['0']['heading'] ?? '';
                         $iggd= $data['pm']['0']['id'] ?? '';
                          $cmobile= $data['pm']['0']['number'] ?? '';
                           $email= $data['pm']['0']['email'] ?? '';
$exp_date_to_apply = $this->request->getPost('exp_date_to_apply');
    $assign_to = $this->request->getPost('assign_to');

                         $TM = new Team_model(); 
		//$data['team'] = $Team->getpost();
		$data['tm'] = $TM->where('id',$assign_to)
                   ->findAll();
                        $fname= $data['tm']['0']['firstname'] ?? '';
                        $tmobile= $data['tm']['0']['mobile_no'] ?? '';
                         //$iggd= $data['pm']['0']['id'];
                      //exit();

		$refused_note=$this->request->getPost('refused_note');
	
	refuse_mail_team($iggd,$name,$refused_note,$refusal_letter);


$message1="Hi Team Refused -".$iggd." -Name-".$name." note  -".$refused_note." ";


//$phone = array('17789887731','17782281017','17782575507','17782575508','17789527144','17786867870');
$phone = array('12368661740');
 send_sms($message1,$phone);

refused_mail_client($name,$fname,$cmobile,$email,$refusal_letter);

 }






$url = 'Siaportal/view_client';
					echo'
					<script>
					alert("Record update Successfuly")
					window.location.href = "'.base_url().'/'.$url.'";
					</script>
					';	
}
else{

$url = 'Siaportal/view_client';
					echo'
					<script>
					alert("Record Not update Successfuly")
					window.location.href = "'.base_url().'/'.$url.'";
					</script>
					';	

}
}





else{

 	$Team = new Team_model(); 
	//$data['team'] = $Team->getpost();
	$data['team'] = $Team->where('type','Employee')
                   ->findAll();

                   $cpm = new Client_application_model(); 
	//$data['team'] = $Team->getpost();
	$data['cpm'] = $cpm->getclient11($id);

                  $type_id = $data['cpm']['0']['type'];

               $app_status = $data['cpm']['0']['application_status'];



$vmm = new Voice_msg_model(); 
	//$data['team'] = $Team->getpost();
	$data['voice_msg'] = $vmm->where('client_application_id',$id)
                   ->findAll();

                  $Prospect = new Prospect_model(); 
	
	$data['profile'] = $Prospect->where('id',$sid)
                   ->findAll();



                   $cdm = new Client_document_model(); 
	//$data['team'] = $Team->getpost();
	$data['doc'] = $cdm->where('application_id',$id)
						->where('upload_by','Client')
                   ->findAll();

$data['doc1'] = $cdm->where('application_id',$id)
						->where('upload_by','Sia')
                   ->findAll();

//echo "hi";
//exit();
               if($app_status=='35'){

$sm = new Status_model(); 
	//$data['team'] = $Team->getpost();

	$data['status'] = $sm->getpost_status($type_id);
	
	
}else{

$sm = new Status_model(); 
	//$data['team'] = $Team->getpost();

	$data['status'] = $sm->getpost_status35($type_id,$app_status);

}	
	
$data['cpml'] = $cpm->where('id',$id)
                   ->findAll();

                     $acc = new Account_model(); 
                   $data['acc'] = $acc->where('app_id',$id)
                   ->findAll();


		return view('admin/canadian_exp_class/edit_canadian_exp_class_new',$data);
}
}
///-------------------

//////////new end

public function full_canadian_exp_class($category,$id,$sid){


 

                   $cpm = new Client_application_model(); 
  //$data['team'] = $Team->getpost();
  $data['cpm'] = $cpm->getclient11($id);

                  $type_id = $data['cpm']['0']['type'];

               $app_status = $data['cpm']['0']['application_status'];
  $assign_to = $data['cpm']['0']['assign_to'];

  $Team = new Team_model(); 
  //$data['team'] = $Team->getpost();
  $data['team'] = $Team->where('id',$assign_to)
                   ->findAll();


$vmm = new Voice_msg_model(); 
  //$data['team'] = $Team->getpost();
  $data['voice_msg'] = $vmm->where('client_application_id',$id)
                   ->findAll();

                  $Prospect = new Prospect_model(); 
  
  $data['profile'] = $Prospect->where('id',$sid)
                   ->findAll();



                   $cdm = new Client_document_model(); 
  //$data['team'] = $Team->getpost();
  $data['doc'] = $cdm->where('application_id',$id)
            ->where('upload_by','Client')
                   ->findAll();

$data['doc1'] = $cdm->where('application_id',$id)
            ->where('upload_by','Sia')
                   ->findAll();

//echo "hi";
//exit();
               if($app_status=='35'){

$sm = new Status_model(); 
  //$data['team'] = $Team->getpost();

  $data['status'] = $sm->getpost_status($type_id);
  
  
}else{

$sm = new Status_model(); 
  //$data['team'] = $Team->getpost();

  $data['status'] = $sm->getpost_status35($type_id,$app_status);

} 
  
$data['cpml'] = $cpm->where('id',$id)
                   ->findAll();


    return view('admin/canadian_exp_class/full_view_canadian_exp_class',$data);
}


}