<?php

function invitation_received_team_mail($iggd,$name,$invitation_date_tantative,$invitation_date_final){
  $From="Sia Immigration";
           // session email is empty when the login session has expired -> setFrom(null) crashed (Whoops)
           $ee = session()->get('email');
           $emaill = !empty($ee) ? $ee : 'no-reply@siaimmigration.com';

          $subject  = "Invitation received id-".$iggd." Name-".$name."";
          //$subject  = "Profile in Process"; 
          //$subject  = "Lended  Application Fee";            
          $headers  = "MIME-Version: 1.0\r\n";
          $headers .= "Content-type: text/html; charset=iso-8859-1\r\n";          
         // $headers.="From: \"".$From."\"<".$emaill."> \r\n";
           $headers .= 'From:  ' . $From . ' <' . $emaill .'>' . " \r\n" .
            'Reply-To: '.  $emaill . "\r\n" .
            'X-Mailer: PHP/' . phpversion();
          $message =' Hi Team <br>';
          $message .= 'Invitation received<br>';
          $message .= 'Date : ' .date('d/m/Y').'<br>';
          $message .= 'Tentative Submission Date : ' .$invitation_date_tantative.'<br>';
          $message .= 'Final Submission Date : ' .$invitation_date_final.'<br>';  
          

  
 // @mail('info@siaimmigration.com,admin@siaimmigration.com,office@siaimmigration.com,kam@siaimmigration.com,mkj@siaimmigration.com,no-reply@siaimmigration.com',$subject,$message,$headers);

    helper('smtp_helper');
  $email1 = \Config\Services::email();
    $config = get_smtp_settings();
    $email1->initialize($config);
$message1 = preg_replace('/\\\\/', '', $message);
						$cc = array('no-reply@siaimmigration.com');
				$to = ['info@siaimmigration.com','admin@siaimmigration.com','ds@siaimmigration.com','office@siaimmigration.com','kam@siaimmigration.com','mkj@siaimmigration.com','Reach@siaimmigration.com','support@siaimmigration.com','consult@siaimmigration.com','care@siaimmigration.com'];

			
				
				$email1->setFrom($emaill, $From);
    $email1->setTo($to);
    $email1->setCC($cc);
    $email1->setReplyTo($emaill);
    $email1->setSubject($subject);
    $email1->setMessage($message1);
    $email1->send();


}

// Invitation Received for FSW, FSTW, CEC, AINP, MINP, SINP, NSNP, BC PNP SW In Can / Overseas / Healthcare:
// finds the client + assigned team member from the application, then team mail + SMS + client mail.
function invitation_received_status_mail($app_id,$assign_to,$invitation_date_tantative,$invitation_date_final){
    $app = (new \App\Models\Client_application_model())->where('id',$app_id)->first();
    if(empty($app)) return;

    $pm = (new \App\Models\Prospect_model())->where('id',$app['siaportalid'])->first();
    if(empty($pm)) return;

    $tm = $assign_to ? (new \App\Models\Team_model())->where('id',$assign_to)->first() : null;
    $fname   = $tm['firstname'] ?? '';
    $tmobile = $tm['mobile_no'] ?? '';

    invitation_received_team_mail($pm['id'],$pm['heading'],$invitation_date_tantative,$invitation_date_final);

    $message1="Hi Team Invitation received-".$pm['id']." -Name-".$pm['heading']." - Final Submission Date-".$invitation_date_final." ";
    send_sms($message1,array('12368661740'));

    invitation_received_client_mail_msg($pm['heading'],$fname,$tmobile,$pm['number'],$pm['email']);
}

//function invitation_received_client_mail_msg($name,$tname,$tmobile,$cmobile,$email){}

 function invitation_received_client_mail_msg($name,$tname,$tmobile,$cmobile,$email){



					$From="Sia Immigration";
				$ee = session()->get('email');
           // session email is empty when the login session has expired -> setFrom(null) crashed (Whoops)
           $emaill = !empty($ee) ? $ee : 'no-reply@siaimmigration.com';

					//$subject  = "New Job Available -".ucfirst($type).",Date-".date('d/m/Y')."";
					//$subject  = "";	
					$subject  = "Invitation received";						
					$headers  = "MIME-Version: 1.0\r\n";
 					$headers .= "Content-type: text/html; charset=iso-8859-1\r\n"; 					
 					//$headers.="From: \"".$From."\"<".$emaill."> \r\n";
           $headers .= 'From:  ' . $From . ' <' . $emaill .'>' . " \r\n" .
            'Reply-To: '.  $emaill . "\r\n" .
            'X-Mailer: PHP/' . phpversion();
 					//$message =' Wishing you a fabulous birthday! As you celebrate this special day, do know that you are tremendously treasured. May there be an abundance of joy and happiness in your life and we wish all your dream come true.<br>';
					$message ='<body style="background-color:#f1f1f1;">
  <div style="background-color:#f1f1f1; color:#006495; width: 100%; min-width: 100%; padding:0px; margin:0px;">
  <table border="0" bgcolor="#f1f1f1" cellpadding="0" cellspacing="0" width="100%" style="background-color:#f1f1f1; width:100%; padding:15px;">
  <tr>
  <td>
    <table border="0" bgcolor="#f1f1f1" cellpadding="0" cellspacing="0" width="100%" style="border:1px solid #ccc;padding:15px;max-width:600px; margin:0px auto; background-color:#fff; color:#006495;">
      <tbody>
        <tr>
          <td align="center" valign="top">
            
            <table align="center" border="0" cellpadding="0" cellspacing="0" width="100%">
              <tbody>
                <tr>
                  <td valign="top">
                    <table border="0" cellpadding="0" cellspacing="0" width="100%" style="min-width:100%;">
                      <tbody>
                        <tr>
                          <td valign="top">
                            
                            <table align="left" border="0" cellpadding="0" cellspacing="0" style="max-width:100%;min-width:100%;" width="100%">
                              <tbody>
                                <tr>
                                  <td valign="top" style="padding:0px 18px 9px;line-height:100%;"><img src="https://www.siaimmigration.com/mailer-images/01/left-top.png" width="190" height="80" alt="left-top.png">
                                  </td>
                                  <td valign="top" style="padding:0px 18px 9px;line-height:100%;text-align:right;"><img src="https://www.siaimmigration.com/mailer-images/01/right-top.png" width="200" height="100" alt="right-top.png">
                                  </td>
                                </tr>
                                <tr>
                                  <td colspan="2">
                                    <div style="border-top:1px dashed #999;margin:5px 0px;display:block;"></div>
                                  </td>
                                </tr>
                              </tbody>
                            </table>
                          </td>
                        </tr>
                      </tbody>
                    </table>
                    <table border="0" cellpadding="0" cellspacing="0" width="100%" style="min-width:100%;">
                      <tbody>
                        <tr>
                          <td valign="top" style="padding-top:9px;">
                          </td>
                        </tr>
                      </tbody>
                    </table>
                    <table border="0" cellpadding="0" cellspacing="0" width="100%" style="min-width:100%;">
                      <tbody>
                        <tr>
                          <td valign="top">                            </td>
                          </tr>
                          <tr>
                            <td>&nbsp;</td>
                          </tr>
                           <tr>
                            <td>&nbsp;</td>
                          </tr>
                          <tr>
                            <td valign="top">                              </td>
                            </tr>
                            <tr>
                              <td>Dear '.$name.'</td>
                        </tr>
                            <tr>
                              <td>&nbsp;</td>
                            </tr>
                            <tr>
                              <td>Greetings From Sia immigration.
</td>
                        </tr>
                            <tr>
                              <td>We would like to inform you that your Invitation received successfully .

</td>
                            </tr>
                            <tr>
                              <td>&nbsp;</td>
                            </tr>
                            <tr>
                              <td>&nbsp;</td>
                            </tr>
                            <tr>
                              <td>&nbsp;</td>
                            </tr>
                            <tr>
                              <td>&nbsp;</td>
                            </tr>
                            <tr>
                              <td>Best Regards,</td>
                            </tr>
                            <tr>
                              <td>Sia immigration Solutions Team</td>
                            </tr>
                            <tr>
                              <td>&nbsp;</td>
                            </tr>
                            <tr>
                              <td>&nbsp;</td>
                            </tr>
                            <tr>
                              <td>&nbsp;</td>
                            </tr>
                            <tr>
                              <td>&nbsp;</td>
                            </tr>
                            <tr>
                              <td>&nbsp;</td>
                            </tr>
                            <tr>
                              <td>&nbsp;</td>
                            </tr>
                            <tr>
                              <td>&nbsp;</td>
                            </tr>
                            
                            
                            <tr>
                              <td>                                  </td>
                                </tr>
                                <tr>
                                  <td valign="top" style="border-top:2px solid #ccc;"></td>
                                </tr>
                                <tr>
                                  <td valign="top" align="center">
                                    <table width="331" border="0">
                                      <tr>
                                        <th width="100" scope="row">
                                                                               </th>
                                        <td width="133">
                                          <a href="https://siaimmigration.com/home/accreditations" target="_blank"><img src="https://www.siaimmigration.com/mailer-images/04/three-best.png" width="100" height="82" alt="three-best.png"></a>                                        </td>
                                      </tr>
                                      <tr>
                                        <td></td>
                                      </tr>
                                    </table>                                  </td>
                                </tr>
                                <tr>
                                  <td valign="top" align="center">
                                    
                                                                          </td>
                                    </tr>
                                  </tbody>
                                </table>
                  </td>
                            </tr>
                          </tbody>
                        </table>
                      </td>
                    </tr>
                    <tr>
                      <td align="center" valign="top"></td>
                    </tr>
                    <tr>
                      <td align="center" valign="top"><strong><a href="https://www.siaimmigration.com/" target="_blank" style="text-decoration:none;color:#4fa4db;">SiaImmigration</a></strong> | All Rights Reserved</td>
                    </tr>
                    <tr>
                      <td align="center" valign="top"></td>
                    </tr>
                  </tbody>
                </table>
				  </td>
  </tr>
  </table>
                </div>
              </body>
';
					
//@mail($email.',no-reply@siaimmigration.com',$subject,$message,$headers);

helper('smtp_helper');
  $email1 = \Config\Services::email();
    $config = get_smtp_settings();
    $email1->initialize($config);
$message1 = preg_replace('/\\\\/', '', $message);
						$cc = array('no-reply@siaimmigration.com');
				$to = [$email];

			
				
				$email1->setFrom($emaill, $From);
    $email1->setTo($to);
    $email1->setCC($cc);
    $email1->setReplyTo($emaill);
    $email1->setSubject($subject);
    $email1->setMessage($message1);
    $email1->send();



$message1="Dear  ".$name."   We would like to inform you that your Invitation received successfully .
";



	 $mobile_number=$cmobile;
	//exit();
	
		$curl = curl_init();


curl_setopt_array($curl, array(
 CURLOPT_URL => "https://www.thetexting.com/rest/sms/json/message/send",
 CURLOPT_RETURNTRANSFER => true,
 CURLOPT_ENCODING => "",
 CURLOPT_MAXREDIRS => 10,
 CURLOPT_TIMEOUT => 30,
 CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
 CURLOPT_CUSTOMREQUEST => "POST",
 CURLOPT_POSTFIELDS => "api_secret=brx3ztor17j69we&api_key=brx3ztor17j69we&from=17809008874&to=".$mobile_number."&text=".urlencode($message1)."&type=text",
 CURLOPT_HTTPHEADER => array(
 "cache-control: no-cache",
 "content-type: application/x-www-form-urlencoded",
 ),
));


$response = curl_exec($curl);
$err = curl_error($curl);
curl_close($curl);





}
?>