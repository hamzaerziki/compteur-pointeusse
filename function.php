  <?php


    require_once __DIR__ . "/variables.php";
   

    /*======================================Function===========================================================================*/


    //==========fetch data from a url using summary url===========================================  
    function datafetchSummary($Boutique)
    {

        // Specify the URL of the website to fetch data from
        $url = "http://" . $Boutique . "/cgi-bin/videoStatServer.cgi?action=getSummary&channel=1";

        $username = 'admin';
        $password = 'D@hu@2026@.';

        // Create a new cURL resource
        $ch = curl_init();

        // Set the cURL options
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_DIGEST);
        curl_setopt($ch, CURLOPT_USERPWD, "$username:$password");
        curl_setopt($ch, CURLOPT_TIMEOUT, 1); // 
        // Execute the cURL request

        $response = curl_exec($ch);

        // Check for errors²
        if (curl_errno($ch)) {
            // echo 'cURL error: ' . curl_error($ch);
            return  false;
        }





        // Close the cURL resource
        curl_close($ch);

        if ($response === false) {
            // handle error
            return false;
        } else {


            $data = $response;


            return $data;
        }
    }
    /**==========END Of datafetchSummary ============================ */





    //==========fetch data from a url with token===============================
    function datafetch($StartTime, $EndTime, $Boutique, $Granularuty = "Day")
    {

        $result = getTokenAndCount($StartTime, $EndTime, $Boutique, $Granularuty);




        // Check if token and count were obtained successfully
        if (empty($result)) {
            return false;
        }
        //============ receive token and count=== 
        $token =  $result[0];
        $count =  $result[1];
        //======================================



        // Specify the URL of the website to fetch data from
        $url = "http://" . $Boutique . "/cgi-bin/videoStatServer.cgi?action=doFind&channel=1&token=" . $token . "&beginNumber=0&count=" . $count;

        $username = 'admin';
        $password = 'D@hu@2026@.';

        // Create a new cURL resource
        $ch = curl_init();

        // Set the cURL options
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_DIGEST);
        curl_setopt($ch, CURLOPT_USERPWD, "$username:$password");
        curl_setopt($ch, CURLOPT_TIMEOUT, 120); // 
        // Execute the cURL request
        $response = curl_exec($ch);

        // Check for errors
        if (curl_errno($ch)) {
            // echo 'cURL error: ' . curl_error($ch);
            return  false;
        }





        // Close the cURL resource
        curl_close($ch);

        if ($response === false) {
            // handle error
            return false;
        } else {

            // Split the data string by the space character
            /**===========remove Found=========  */
            // $data=preg_replace("/found=\d+\s/", "", $response);
            $data = $response;


            return $data;
        }
    }

    /**==========END Of datafetch ============================ */


    // ==========get the value of Token And Count Number==========
    function getTokenAndCount($StartTime, $EndTime, $Boutique)
    {
        // Specify the URL of the website to fetch data from
        $url = "http://" . $Boutique . "/cgi-bin/videoStatServer.cgi?action=startFind&channel=1&condition.StartTime=" . $StartTime . "&condition.EndTime=" . $EndTime . "&condition.Granularity=Hour";
        $username = 'admin';
        $password = 'D@hu@2026@.';

        // Create a new cURL resource
        $ch = curl_init();

        // Set the cURL options
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_DIGEST);
        curl_setopt($ch, CURLOPT_USERPWD, "$username:$password");
        curl_setopt($ch, CURLOPT_TIMEOUT, 180);



        // Execute the cURL request
        $response = curl_exec($ch);

        // Check for errors
        if (curl_errno($ch)) {
            // echo 'cURL error:'. curl_error($ch);
            return false;
        }

        // Close the cURL resource
        curl_close($ch);

        if ($response === false) {
            // handle error
            return false;
        } else {

            $data = $response;
            // Extract the token value
            preg_match('/token=([0-9]+)/', $data, $matches);
            $token = $matches[1] ?? null;

            // Extract the totalCount value
            preg_match('/totalCount=([0-9]+)/', $data, $matches);
            $totalCount = $matches[1] ?? null;

            // If either value is missing, the startFind request didn't return
            // a usable response (e.g. bad request) — treat as a failure.
            if ($token === null || $totalCount === null) {
                return false;
            }

            return [$token, $totalCount];
        }
    }



    /*==========End Of getTokenAndCount=========================================*/


    //==========get Data And split it to display it in table========================

    function formatData($data)
    {

        // Check if input data contains error message
        if (strpos($data, "Error\r\nBad Request!\r\n") !== false) {
            return false;
        }
        // Split the text data into line

        $lines = explode("\n", $data);

        // Extract the "found" value
        $found = (int) (explode("=", $lines[0])[1] ?? 0);

        // Create an array to hold the structured data
        $info = [];

        // Loop over the remaining lines and extract the key-value pairs
        for ($i = 1; $i < count($lines); $i += 6) {
            if (isset($lines[$i + 1]) && isset($lines[$i + 2]) && isset($lines[$i + 3]) && isset($lines[$i + 5])) {
                $entry = [
                    "channel" => (int) explode("=", $lines[$i])[1],
                    "end_time" => explode("=", $lines[$i + 1])[1],
                    "EnteredSubtotal" => (int) explode("=", $lines[$i + 2])[1],
                    "ExitedSubtotal" => (int) explode("=", $lines[$i + 3])[1],
                    //"rule_name" => explode("=", $lines[$i+4])[1],
                    "start_time" => explode("=", $lines[$i + 5])[1],
                ];
                $info[] = $entry;
            }
        }


        // Create an array to hold the final structured data
        $output = [
            "found" => $found,
            "info" => $info,
        ];

        // Convert the structured data to JSON
        $json_output = json_encode($output);



        // Convert JSON string to PHP array
        $data = json_decode($json_output, true);

        
    
        return $data;
    }

    function formatData2($data)
    {

        // Check if input data contains error message
        if (strpos($data, "Error\r\nBad Request!\r\n") !== false) {
            return false;
        }
        // Split the text data into line

        $lines = explode("\n", $data);

        // Extract the "found" value
        $found = (int) (explode("=", $lines[0])[1] ?? 0);

        // Create an array to hold the structured data
        $info = [];

        // Loop over the remaining lines and extract the key-value pairs
        for ($i = 1; $i < count($lines); $i += 7) {
            if (isset($lines[$i + 1]) && isset($lines[$i + 2]) && isset($lines[$i + 3]) && isset($lines[$i + 6])) {
                $entry = [
                    "channel" => (int) explode("=", $lines[$i])[1],
                    "end_time" => explode("=", $lines[$i + 1])[1],
                    "EnteredSubtotal" => (int) explode("=", $lines[$i + 2])[1],
                    "ExitedSubtotal" => (int) explode("=", $lines[$i + 3])[1],
                    //"PassedSubtotal" => (int) explode("=", $lines[$i+4])[1],
                    //"rule_name" => explode("=", $lines[$i+5])[1],
                    "start_time" => explode("=", $lines[$i + 6])[1],
                ];
                $info[] = $entry;
            }
        }


        // Create an array to hold the final structured data
        $output = [
            "found" => $found,
            "info" => $info,
        ];

        // Convert the structured data to JSON
        $json_output = json_encode($output);



        // Convert JSON string to PHP array
        $data = json_decode($json_output, true);

        
    
        return $data;
    }

    function checkAndFormatData($boutique, $fetchedData) {
        // Vérifie la boutique et utilise la fonction appropriée pour formater les données
        if ($boutique !== 'SCD014' && $boutique !== 'GSCD07' && $boutique !== 'BOSS01') {
            $formattedData = formatData($fetchedData);
        } else {
            $formattedData = formatData2($fetchedData);
        }
    
        return $formattedData;
    }

    function formatDataSummary($data)
    {

        // Check if input data contains error message
        if (strpos($data, "Error\r\nBad Request!\r\n") !== false) {
            return false;
        }
        // Split the text data into line
        //$js = json_encode($data);
        $lines = explode("\n", $data);





        // Create an array to hold the structured data
        $info = [];



        $entry = [
            "channel" => (int) explode("=", $lines[0]),
            "EnteredSubtotal.Hour" => explode("=", $lines[1])[1],
            "EnteredSubtotal.Today" => (int) explode("=", $lines[2])[1],
            "EnteredSubtotal.Total=" => (int) explode("=", $lines[3])[1],
            "ExitedSubtotal.Hour" => (int) explode("=", $lines[5])[1],
            "ExitedSubtotal.Today" => (int) explode("=", $lines[6])[1],
            "ExitedSubtotal.Total" => (int) explode("=", $lines[7])[1],

        ];
        $info[] = $entry;





        // Create an array to hold the final structured data    
        $output = [

            "info" => $info,
        ];

        // Convert the structured data to JSON
        $json_output = json_encode($output);



        // Convert JSON string to PHP array
        $data = json_decode($json_output, true);


        return $data;
    }
    /*==========End Of formatDataSummary=========================*/

    //==========ping to Liste Of Ip Adresse========================


    function ping($array)

    {
        $background = '';

        echo "
    <div class='mt-5 container text-center'>
    <table id='example' class='display w-100' >
    <thead>
      
        <tr>
            <th>Boutique</th>
           
            <th>Adress IP</th>
            <th>Status</th>
            
        </tr>
    </thead>
    <tbody>
    ";


        // Loop through each IP address and ping it
        foreach ($array as $key => $ip) {







            // exec("ping -n 2 -w 500   $ip", $output, $return_code);
            exec("ping -n 2   $ip", $output, $return_code);

            // Check if the ping was successful or not
            if ($return_code === 0) {
                $status = "connected!";
                $background = '';
            } else {
                $status = "Error!";
                $background = "bg-dg";
                // send_notification( "Ping Error ","IP address $ip is not responding to pings.");
            }


            // Add row to table

            echo "<tr class=" . $background . "><td>$key</td><td>$ip</td><td>$status</td></tr>";
        }

        // Close table
        echo "</tbody></table></div>";
    }




    function pingCron($array, $cm)
    {

        // Loop through each IP address and ping it
        foreach ($array as $key => $ip) {
            exec("ping -n 2 -w 500   $ip", $output, $return_code);

            // Check if the ping was successful or not
            if ($return_code === 0) {
                $status = "connected!";
            } else {
                $status = "Error!";

                array_push($cm, $key);
                // send_notification( "Ping Error ","IP address $ip is not responding to pings.");
            }
        }
    }


    function login($username, $password)
    {

        if ($username != "user" || $password != "user0123") {


            echo "<script>alert('Veuillez verifier votre mot de passe ou username')</script>";
        } else {
            $_SESSION["username"] = $username;
            header("location:index.php");
        }
    }


















    //==========Dev function================================
    function dd($var)
    {
        var_dump($var);
        die();
    }
    /**==========End dd======================= */


    function urlIs($uri)
    {

        return $_SERVER['REQUEST_URI'] === $uri;
    }
