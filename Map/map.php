<!DOCTYPE html>
<html lang="en">
<head>
    <title>Display a map</title>
    <meta property="og:description" content="Initialize a map in an HTML element with MapLibre GL JS." />
    <meta property="og:category" content="Getting Started" />
    <meta property="og:order" content="1" />
    <meta property="og:created" content="2025-06-25" />
    <meta charset='utf-8'>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel='stylesheet' href='https://unpkg.com/maplibre-gl@6.23.0/dist/maplibre-gl.css' />

    <style>
        body { margin: 0; padding: 0; }
        html, body, #map { height: 100%; }
		.posMarker {
			width: 16px;
			height: 16px;
			border-radius: 50%;
			background-color: transparent; 
			align-items: center;
			justify-content: center;
		}
		.circle-marker {
			width: 8px;
			height: 8px;
			border-radius: 50%;
			background-color: transparent; 
			align-items: center;
			justify-content: center;
		}
		.text-marker {
            font: "bold 120px arial,serif";
            background-color: transparent; 
			color: transparent; 
			align-items: top;
			justify-content: center;
		}
    </style>
</head>
<body>
<div id="map"></div>
<script type="module">

    //------------------------------------------------------------------------------------------
    //  Variablen deklarieren
    //------------------------------------------------------------------------------------------

    var reConnectInterval;
    var socketOpen = "";   // Replace Hook
    var enableAutoZoom = true;   // Replace Hook
    var ManualActionDelayTime = 0;   // Replace Hook
    var enableRotation = true;   // Replace Hook
    var ws;
    var delayTimer;
    var posMarker;

    var layers = [];
    var Markers = [];  // Replace Hook
    var numMovable = 0;  // Replace Hook

    let url = new URL(document.URL);
    let add = url.search==''?'?':'&';

    //------------------------------------------------------------------------------------------
    //  Bibliothek laden
    //------------------------------------------------------------------------------------------

    import * as maplibregl from 'https://unpkg.com/maplibre-gl@6.23.0/dist/maplibre-gl.mjs';

    //------------------------------------------------------------------------------------------
    //  Zoombereich festlegen
    //------------------------------------------------------------------------------------------

    const coordinates = [];

    var center = [13.4050, 52.5200];
    Markers.forEach(function(Marker){ 
        if(Marker.zoom)coordinates.push(Marker.position);
        if(Marker.zoom)center = Marker.position;
    })

    //------------------------------------------------------------------------------------------
    //  Karte definieren
    //------------------------------------------------------------------------------------------

    const map = new maplibregl.Map({
        container: 'map',
        style: 'https://tiles.openfreemap.org/styles/liberty',
        center: center,          // [Längengrad, Breitengrad]
        zoom: 20,                // Ab Zoom 15 werden 3D-Gebäude sichtbar
        pitch: 10,               // Kippwinkel der Karte für den 3D-Effekt
        pitchWithRotate: false,
    });

    const bounds = new maplibregl.LngLatBounds(coordinates[0], coordinates[0]);
    for (const coord of coordinates) {
        bounds.extend(coord);
    }

    map.fitBounds(bounds, {
        padding: 100,       // Abstand zum Kartenrand in Pixeln (sehr wichtig für gute Optik)
        maxZoom: 16,       // Verhindert zu nahes Heranzoomen bei nur einem Punkt
        duration: 1000     // Animationsdauer in ms (0 für sofortigen Sprung)
    });

    //------------------------------------------------------------------------------------------
    //  Karte auf Deutsch umstellen
    //------------------------------------------------------------------------------------------

    map.on('style.load', () => {
        const layers = map.getStyle().layers;
        for (const layer of layers) {
            const textField = layer.layout?.['text-field'];
            if (layer.type === 'symbol' && textField) {
                if (textField !== undefined && JSON.stringify(textField).includes('name_en')) {
                    map.setLayoutProperty(layer.id, 'text-field', [
                        'coalesce',
                        ['get', 'name_de'],
                        ['get', 'name']
                    ]);
                }
            }
        }
    });

    //------------------------------------------------------------------------------------------
    //  Karte zoomen und rotieren?
    //------------------------------------------------------------------------------------------

    map.touchPitch.disable();
    if(!enableRotation){
        map.dragRotate.disable();
        map.keyboard.disable();
        map.touchZoomRotate.disableRotation();
    }

    const nav = new maplibregl.NavigationControl({
        showZoom: true,
        showCompass: true,
        visualizeRoll: true,
    });
    map.addControl(nav, 'top-right');

    //------------------------------------------------------------------------------------------
    // AutoZoom für x Sekunden nach manueller Bedienung blockieren.
    //------------------------------------------------------------------------------------------

    map.on('moveend', (event) => {
        if (event.originalEvent) {
            if(ManualActionDelayTime > 0){
                enableAutoZoom = false;
                console.log("AutoZoom disabled")
                clearTimeout(delayTimer);
                delayTimer = setTimeout(() => {
                    console.log("AutoZoom enabled")
                    enableAutoZoom = true;
                    if(typeof ws != "undefined")ws.send(JSON.stringify({"Secret": socketOpen}));
                }, ManualActionDelayTime * 1000);
            }
        }
    });

    //------------------------------------------------------------------------------------------
    //  Positions-Marker für eigene GPS-Position einfügen
    //------------------------------------------------------------------------------------------

    const posIcon = document.createElement('div');
    posIcon.className = 'posMarker';
    posIcon.style = "border: 1.1vmin solid transparent;"

    posMarker = new maplibregl.Marker({
        element: posIcon,
        anchor: 'center' // 'bottom' für klassische Pin-Spitze unten, 'center' für runde Icons
    })
    posMarker.setLngLat([0, 0]);
    posMarker.addTo(map);

    //------------------------------------------------------------------------------------------
    //  eigene GPS-Position
    //------------------------------------------------------------------------------------------

    const options = {
        enableHighAccuracy: true,
        timeout: 5000,
        maximumAge: 0,
    };

    function success(pos) {
        const crd = pos.coords;
        posMarker.setLngLat([crd.longitude, crd.latitude])

    }

    function error(err) {
        console.warn(`ERROR(${err.code}): ${err.message}`);
    }

    //------------------------------------------------------------------------------------------
    // Karteninhalt laden und Marker auf die Karte setzten
    //------------------------------------------------------------------------------------------

	map.on('load', () => {
        Markers.forEach(function(Marker, index){
            console.log(index, Marker)

            //----------------------------------------------------------------------------------
            // Punkt setzten
            //----------------------------------------------------------------------------------
            const el1 = document.createElement('div');
            el1.className = 'circle-marker';
            if(Marker.color != -1)el1.style.backgroundColor = "rgb("+Marker.color+")";

            layers[1000 + index] = new maplibregl.Marker({
                element: el1,
                anchor: 'center'
            })
                .setLngLat(Marker.position) // [Längengrad, Breitengrad]
                .addTo(map);

            //----------------------------------------------------------------------------------
            // Text setzten
            //----------------------------------------------------------------------------------
            if(Marker.show){
                const el2 = document.createElement('div');
                el2.innerHTML = Marker.name;
                if(Marker.color != -1)el2.style.color = "rgb("+Marker.color+")";
                el2.style.font='bold 20px arial,serif';
                el2.style.marginTop='5px';

                layers[2000 + index] = new maplibregl.Marker({
                    element: el2,
                    anchor: 'top' // 'bottom' für klassische Pin-Spitze unten, 'center' für runde Icons
                })
                    .setLngLat(Marker.position) // [Längengrad, Breitengrad]
                    .addTo(map);
            }

            //----------------------------------------------------------------------------------
            // Icon setzten
            //----------------------------------------------------------------------------------
            if(Marker.hasIcon){
                var img = new Image();
                img.src=url+"&icon="+Marker.id;
                const el3 = document.createElement('div');
                img.onload = function() {
                    img.style.height = (img.height * Marker.scale)+'px';
                    el3.append(img);
                };

                layers[3000 + index] = new maplibregl.Marker({
                    element: el3,
                    anchor: 'bottom'
                })
                .setLngLat(Marker.position) // [Längengrad, Breitengrad]
                .addTo(map);
            }
        });
        document.dispatchEvent(new Event("mapLoaded"));
    });	

    //----------------------------------------------------------------------------------
    // Control-Button
    //----------------------------------------------------------------------------------
    // 3D-Darstellung
    //----------------------------------------------------------------------------------

    class Control3D {
        constructor(active) {
            this.active = active;
        }

        set3D(active) {
            console.log('set3D', active);
            this.active = active;
            if(active){
                map.easeTo({pitch: 60 });
                this._container.style = "background-color: rgb(255, 200, 200);";
            }else{
                map.easeTo({pitch: 10 });
                this._container.style = "background-color: white";
            }
        }

        onAdd(map) {
            this._map = map;
            this._container = document.createElement('div');
            this._container.className = 'maplibregl-ctrl maplibregl-ctrl-group';
            this._container.innerHTML = '<button type="button">3D</button>';
            this._container.style = "background-color: white";
            this._container.addEventListener('click', () => {this.set3D(!this.active);});
            return this._container;
        }
        onRemove() {
            this._container.remove();
            this._map = undefined;
        }
    }
    const control3D = new Control3D();
    map.addControl(control3D, 'top-right');
    control3D.set3D(false);  // Replace Hook

    //----------------------------------------------------------------------------------
    // eigene Position
    //----------------------------------------------------------------------------------

    class ControlGPS {
        constructor(active) {
            this.active = active;
        }

        setGPS(active) {
            console.log('setGPS', active);
            this.active = active;
            if(active){
                this._id = navigator.geolocation.watchPosition(success, error, options);
                posIcon.style = "border: 1.1vmin solid red;";
                this._container.style = "background-color: rgb(255, 200, 200);";
            }else{
                navigator.geolocation.clearWatch(this._id);
                posIcon.style = "border: 1.1vmin solid transparent;"
                this._container.style = "background-color: white";
            }
        }

        onAdd(map) {
            this._map = map;
            this._container = document.createElement('div');
            this._container.className = 'maplibregl-ctrl maplibregl-ctrl-group';
            this._container.innerHTML = '<button type="button">GPS</button>';
            this._container.style = "background-color: white";
            this._container.addEventListener('click', () => {this.setGPS(!this.active);});
            return this._container;
        }
        onRemove() {
            this._container.remove();
            this._map = undefined;
        }
    }
    const controlGPS = new ControlGPS();
    map.addControl(controlGPS, 'top-left');
    controlGPS.setGPS(true);  // Replace Hook



    map.on('click', function(evt){
        if(numMovable > 0){
            const { lng, lat } = evt.lngLat;
            var NewPosition = JSON.stringify([lng, lat]);

            let popup = new maplibregl.Popup()

            const select = document.createElement("select");
            select.id = "move-select";

            // Optional placeholder
            select.add(new Option("verschiebe...", "", true, false));
            //select.options[0].disabled = true;
            select.add(new Option("...nichts", "")); // new Option(text, value)

            Markers.forEach((Marker) => {
                console.log("Marker:", Marker);
                if(Marker.movable)select.add(new Option(Marker.name, Marker.id)); // new Option(text, value)
            });

            document.body.appendChild(select);

            select.addEventListener("change", (event) => {
                if(event.target.value != ""){
                    var msg = {"Token":event.target.value, "Position": NewPosition, "Secret": socketOpen}
                    console.log(JSON.stringify(msg));
                    if(typeof ws != "undefined")ws.send(JSON.stringify(msg));

                }
                popup.remove();
            });

            popup.setLngLat([lng, lat])
            popup.setDOMContent(select)
            popup.addTo(map);
        }
    });

    //---------------------------------------------------------------------------------------------------------
    //		Initialisierung
    //---------------------------------------------------------------------------------------------------------
    
    document.addEventListener("mapLoaded", () => {
        manageWebSocket();
        setTimer();

        document.onvisibilitychange = () => {
            if (document.visibilityState === "hidden") {
                unsetTimer();
                ws.close();
            }else{
                manageWebSocket();
                setTimer();
            }
        };
    });

    //---------------------------------------------------------------------------------------------------------
    //		Timer setzen
    //---------------------------------------------------------------------------------------------------------

    function setTimer() {
        reConnectInterval = self.setInterval(function(){manageWebSocket();}, 1000);
    };

    //---------------------------------------------------------------------------------------------------------
    //		Timer zurücksetzen
    //---------------------------------------------------------------------------------------------------------

    function unsetTimer() {
        clearInterval(reConnectInterval);
    };

    //---------------------------------------------------------------------------------------------------------
    //		der WebSocket
    //---------------------------------------------------------------------------------------------------------

    function manageWebSocket() {
        if(document.visibilityState === "hidden")return;
        if((typeof ws != "undefined")&&(ws.readyState != WebSocket.CLOSED))return;
        ws = new WebSocket(url.protocol.replace(/^http/, 'ws') + "//" + url.host + url.pathname);
        ws.onclose = function(event) {
            console.log("WebSocket is NOT active");
        };
        ws.onopen = function(event) {
            console.log("WebSocket is active");
            ws.send(JSON.stringify({"Secret": socketOpen}));
        };
        ws.onmessage = function(msg) {
            let data = JSON.parse(msg.data);
            let pos = JSON.parse(data[0]);
            console.log('Position', data.id, pos);

            Markers.forEach(function(Marker, index){
                if(data.id == Marker.id){
                    Markers[index].position = [pos.lon,pos.lat];
                    layers[1000 + index].setLngLat([pos.lon,pos.lat]);
                    if(Marker.show)layers[2000 + index].setLngLat([pos.lon,pos.lat]);
                    if(Marker.hasIcon)layers[3000 + index].setLngLat([pos.lon,pos.lat]);
                }
            });

            if(enableAutoZoom){
                const coordinates = [];
                Markers.forEach(function(Marker){ 
                    if(Marker.zoom)coordinates.push(Marker.position);
                })

                const bounds = new maplibregl.LngLatBounds(coordinates[0], coordinates[0]);
                for (const coord of coordinates) {bounds.extend(coord);}

                map.fitBounds(bounds, {
                    padding: 100,       // Abstand zum Kartenrand in Pixeln (sehr wichtig für gute Optik)
                    maxZoom: 16,       // Verhindert zu nahes Heranzoomen bei nur einem Punkt
                    duration: 1000     // Animationsdauer in ms (0 für sofortigen Sprung)
                });
            }
        }
    }
</script>
</body>
</html>


