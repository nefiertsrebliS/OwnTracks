<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/HookHelper.php';

class OwnTracksMap extends IPSModuleStrict
{
    use HookHelper;

    #=====================================================================================
    public function Create(): void
    #=====================================================================================
    {

        //Never delete this line!
        parent::Create();

        $this->RegisterPropertyString('Username', '');
        $this->RegisterPropertyString('Password', '');
        $this->RegisterPropertyString('HookName', '');
        $this->RegisterPropertyString('Devices', '{}');
        $this->RegisterPropertyString('Places', '{}');
        $this->RegisterPropertyString('Height', '98%');
        $this->RegisterPropertyString('Width', '100%');
        $this->RegisterPropertyBoolean('AllowMapRotation', false);
        $this->RegisterPropertyBoolean('AllowMapAutoZoom', true);
        $this->RegisterPropertyBoolean('MyPositionDefault', false);
        $this->RegisterPropertyBoolean('Map3dDefault', false);
        $this->RegisterPropertyInteger('ManualActionDelayTime', 0);
        $this->RegisterAttributeString('LoginStatus', '{"Data":[], "LockedIP":[], "Status":102}');
        $this->RegisterAttributeString('verifiedClients', '{}');
        $this->RegisterVariableString('maplink', 'Map', '~HTMLBox');
    }

    #=====================================================================================
    public function Destroy(): void
    #=====================================================================================
    {
        //Never delete this line!
        parent::Destroy();
    }

    #=====================================================================================
    public function ApplyChanges(): void
    #=====================================================================================
    {
        //Never delete this line!
        parent::ApplyChanges();

        $Hookname = $this->ReadPropertyString('HookName');
		if($Hookname !== ''){
			$ids = IPS_GetInstanceListByModuleID('{015A6EB8-D6E5-4B93-B496-0D3F77AE9FE1}');
			$formWebHook = json_decode(IPS_GetConfigurationForm($ids[0]));
			$actions = $formWebHook->actions;
			foreach($actions as $action){
				if($action->caption == 'Hooks (Internal)'){
					foreach($action->values as $value){
						if ($value->TargetID == $this->InstanceID){
							if($value->Hook != $Hookname)$this->UnregisterHook($value->Hook);
						}
					}
				}
			}
			$this->RegisterHook($Hookname);
            $maplink = '<iframe src="/hook/'.$Hookname.'?'.$this->getSecret().'" title="OwnTracks"  width="'.$this->ReadPropertyString('Width').'" height="'.$this->ReadPropertyString('Height').'"></iframe>';
            $this->SetValue('maplink', $maplink);
		}

        $this->ResetLock();

        foreach($this->GetMessageList() as $Message =>$Types) if(array_search(VM_UPDATE, $Types) !== false){
            $this->UnregisterMessage($Message, VM_UPDATE);
        }
        $homeID = IPS_GetInstanceListByModuleID('{45E97A63-F870-408A-B259-2933F7EABF74}')[0];
        foreach(json_decode($this->ReadPropertyString('Devices')) as $device){
            if($device->InstanceID != $homeID){
                $this->RegisterMessage(IPS_GetObjectIDByIdent('position', $device->InstanceID), VM_UPDATE);
            }
        }
    }

    #================================================================================================
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, mixed $Data): void
    #================================================================================================
    {

        switch ($Message) {
            case IM_CHANGESTATUS:
                break;
            case VM_UPDATE:
                $hookID = IPS_GetInstanceListByModuleID('{015A6EB8-D6E5-4B93-B496-0D3F77AE9FE1}')[0];
                $Data["id"]= IPS_GetParent($SenderID);
                WC_PushMessage($hookID, '/hook/'.$this->ReadPropertyString('HookName'), json_encode($Data));
                break;
        }
    }

    #=====================================================================================
    protected function ProcessHookData(): void
    #=====================================================================================
    {
        if (isset($_SERVER['HTTP_UPGRADE']) && (trim($_SERVER['HTTP_UPGRADE']) == 'websocket')) { 
            $content = file_get_contents("php://input");
            $msg = json_decode($content);
            if(!is_object($msg)) return;
            if(!property_exists($msg, "Secret") || $msg->Secret != $this->getSecret())return;
            $this->SendDebug('websocket',$content, 0);
            $hookID = IPS_GetInstanceListByModuleID('{015A6EB8-D6E5-4B93-B496-0D3F77AE9FE1}')[0];
            if(property_exists($msg, "Token") && property_exists($msg, "Position")){
                $newPosition = json_encode([
                    "latitude"=>json_decode($msg->Position)[1],
                    "longitude"=>json_decode($msg->Position)[0]
                ]);

                $places = json_decode($this->ReadPropertyString('Places'));
                foreach($places as &$place){
                    if($place->Token == $msg->Token){
                        $place->Location = $newPosition;
                        break;
                    }
                }
                # SetProperty und ApplyChanges ist erforderlich, um dem User ein Verschieben der Objekte im Webfront zu ermöglichen
                $Data = array();
                $Data[0]=json_encode([
                    "lat"=>json_decode($msg->Position)[1],
                    "lon"=>json_decode($msg->Position)[0]
                ]);;
                $Data["id"]= $msg->Token;
                WC_PushMessage($hookID, '/hook/'.$this->ReadPropertyString('HookName'), json_encode($Data));
                IPS_SetProperty($this->InstanceID, 'Places', json_encode($places));
                IPS_ApplyChanges($this->InstanceID);
            }else{
                foreach($this->GetMessageList() as $SenderID=>$message){
                    $Data = array();
                    $Data[0]= GetValue($SenderID);
                    $Data["id"]= IPS_GetParent($SenderID);
                    WC_PushMessage($hookID, '/hook/'.$this->ReadPropertyString('HookName'), json_encode($Data));
                }
            }
            return;
        }
        if(!$this->ProcessHookSecurity())return;

        if(isset($_GET['icon'])){
            if(is_numeric($_GET['icon'])){
                foreach(json_decode($this->ReadPropertyString('Devices')) as $device)if($device->InstanceID == $_GET['icon'])break;
                $imgdata = base64_decode($device->Icon);
            }else{
                foreach(json_decode($this->ReadPropertyString('Places')) as $place)if($place->Token == $_GET['icon'])break;
                $imgdata = base64_decode($place->Icon);
            }
            $mimetype = $this->getImageMimeType($imgdata);
            $headhtml =  'Content-Type: image/'.$mimetype;
            header($headhtml);
            echo $imgdata;
        }else{
            echo $this->GetMapData();
        }
    }

    #=====================================================================================
    private function GetMapData(): string
    #=====================================================================================
    {
        $map = file_get_contents(__DIR__ . '/map.php');
        $map = str_replace('var socketOpen = "";   // Replace Hook', 'var socketOpen = "'.$this->getSecret().'";', $map);
        $map = str_replace('var enableRotation = true;   // Replace Hook', 'var enableRotation = '.($this->ReadPropertyBoolean("AllowMapRotation")?"true":"false"), $map);
        $map = str_replace('var enableAutoZoom = true;   // Replace Hook', 'var enableAutoZoom = '.($this->ReadPropertyBoolean("AllowMapAutoZoom")?"true;":"false;"), $map);
        $map = str_replace('control3D.set3D(false);  // Replace Hook', 'control3D.set3D('.($this->ReadPropertyBoolean("Map3dDefault")?"true);":"false);"), $map);
        $map = str_replace('controlGPS.setGPS(true);  // Replace Hook', 'controlGPS.setGPS('.($this->ReadPropertyBoolean("MyPositionDefault")?"true);":"false);"), $map);
        $delayTime = $this->ReadPropertyBoolean("AllowMapAutoZoom")?$this->ReadPropertyInteger("ManualActionDelayTime"):0;
        $map = str_replace('var ManualActionDelayTime = 0;   // Replace Hook', 'var ManualActionDelayTime = '.$delayTime.";", $map);

        $Markers = array();

        #---------------------------------------------------------------------------------------
        #   Movable und Token ergänzen
        #---------------------------------------------------------------------------------------
        $places = json_decode($this->ReadPropertyString('Places'));
        foreach($places as &$place){
            $this->SendDebug('Place', json_encode($place), 0);
            if(!property_exists($place, 'Movable'))$place->Movable = false;
            if(!property_exists($place, 'Token') || $place->Token == '')$place->Token = uniqid();
        }
        if(json_decode($this->ReadPropertyString('Places')) != $places){
            IPS_SetProperty($this->InstanceID, 'Places', json_encode($places));
            IPS_ApplyChanges($this->InstanceID);
        }

        $places = json_decode($this->ReadPropertyString('Places'));
        array_multisort(array_column($places,'Order'), $places);
        $this->SendDebug("Places", $this->ReadPropertyString('Places'), 0);

        $numMovable = 0;
        foreach($places as $place){
            $color = substr("000000".dechex($place->Color),-6);
            $colorStr = hexdec(substr($color,0, 2)).','.hexdec(substr($color,2, 2)).','.hexdec(substr($color,4, 2));
            if($place->Color == -1)$colorStr = -1;
            $position = json_decode($place->Location);
            if($place->Movable)$numMovable++;
    
            $Markers[] = array(
                "name"=>$place->Name,
                "show"=>$place->Show,
                "color"=>$colorStr,
                "position"=>array($position->longitude, $position->latitude),
                "hasIcon"=>($place->Icon !== ''),
                "scale"=>$place->Scale,
                "id"=>$place->Token,
                "zoom"=>false,
                "movable"=>$place->Movable
            );
        }
        $map = str_replace('var numMovable = 0;  // Replace Hook', 'var numMovable = '.$numMovable.";", $map);

        $homeID = IPS_GetInstanceListByModuleID('{45E97A63-F870-408A-B259-2933F7EABF74}')[0];
        $devices = json_decode($this->ReadPropertyString('Devices'));
        array_multisort(array_column($devices,'Order'), $devices);

        foreach($devices as $device){
            if($device->InstanceID == $homeID){
                $position = json_decode(IPS_GetProperty($homeID, 'Location'));
                $position->lat = $position->latitude;
                $position->lon = $position->longitude;
            }else{
                $position = json_decode(GetValue(IPS_GetObjectIDByIdent('position', $device->InstanceID)));
            }
            $color = substr("000000".dechex($device->Color),-6);
            $colorStr = hexdec(substr($color,0, 2)).','.hexdec(substr($color,2, 2)).','.hexdec(substr($color,4, 2));
            if($device->Color == -1)$colorStr = -1;
    
            $Markers[] = array(
                "name"=>$device->Name,
                "show"=>$device->Show,
                "color"=>$colorStr,
                "position"=>array($position->lon, $position->lat),
                "hasIcon"=>($device->Icon !== ''),
                "scale"=>$device->Scale,
                "id"=>$device->InstanceID,
                "zoom"=>$device->Zoom,
                "movable"=>false
            );
        }
        $map = str_replace('var Markers = [];  // Replace Hook', 'var Markers = '.json_encode($Markers).';', $map);

        return $map;
    }
        
    #=====================================================================================
    public function GetConfigurationForm(): string
    #=====================================================================================
    {
        return $this->UpdateConfigurationForm(file_get_contents(__DIR__ . '/form.json'));
    }

    #=====================================================================================
    private function getBytesFromHexString(string $hexdata): string
    #=====================================================================================
    {
        $bytes = [];
        for($count = 0; $count < strlen($hexdata); $count+=2){
            $bytes[] = chr(hexdec(substr($hexdata, $count, 2)));
        }
        return implode($bytes);
    }

    #=====================================================================================
    private function getImageMimeType(string $imagedata): mixed
    #=====================================================================================
    {
        $imagemimetypes = array( 
            "FFD8" => "jpeg", 
            "89504E470D0A1A0A" => "png", 
            "474946" => "gif",
            "424D" => "bmp", 
            "4949" => "tiff",
            "4D4D" => "tiff"
        );

        foreach ($imagemimetypes as $hexbytes => $mime){
            $bytes = $this->getBytesFromHexString($hexbytes);
            if (substr($imagedata, 0, strlen($bytes)) == $bytes) return $mime;
        }
        return false;
    }
}
