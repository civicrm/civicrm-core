{*
 +--------------------------------------------------------------------+
 | Copyright CiviCRM LLC. All rights reserved.                        |
 |                                                                    |
 | This work is published under the GNU AGPLv3 license with some      |
 | permitted exceptions and without any warranty. For full license    |
 | and copyright information, see https://civicrm.org/licensing       |
 +--------------------------------------------------------------------+
*}
{if $showDirectly}
  {assign var=height value="350px"}
  {assign var=width  value="425px"}
{else}
  {assign var=height value="600px"}
  {assign var=width  value="100%"}
{/if}
{assign var=defaultZoom value=16}
{crmScript file='js/crm.mapMarker.js'}
{literal}
<script src="//maps.googleapis.com/maps/api/js?{/literal}{if $mapKey}key={$mapKey}{/if}{literal}&sensor=false&callback=initMap" type="text/javascript" defer="defer"></script>
<script type="text/javascript">
    function initMap() {
        var latlng = new google.maps.LatLng({/literal}{$center.lat},{$center.lng}{literal});
        var map = new google.maps.Map(document.getElementById("google_map"));
        map.setCenter(latlng);
        map.setMapTypeId(google.maps.MapTypeId.ROADMAP);
        setMapOptions(map);
    }

    function setMapOptions(map) {
        bounds = new google.maps.LatLngBounds( );
  {/literal}
  {foreach from=$locations item=location}
      {if $location.url and ! $profileGID}
    {literal}
      var data = "{/literal}<a href='{$location.url}'>{$location.displayName}</a><br />{if !$skipLocationType}{$location.location_type}<br />{/if}{$location.address}<br /><br />{ts}Get Directions FROM:{/ts}&nbsp;<input type=hidden id=to value='{$location.displayAddress}'><input type=text id=from size=20>&nbsp;<a href=\"#\" onclick=\"gpopUp(); return false;\">&raquo; Go</a>";
      {else}
    {capture assign="profileURL"}{crmURL p='civicrm/profile/view' q="reset=1&id=`$location.contactID`&gid=$profileGID"}{/capture}
    {literal}
      var data = "{/literal}<a href='{$profileURL}'>{$location.displayName}</a><br />{if !$skipLocationType}{$location.location_type}<br />{/if}{$location.address}<br /><br />{ts}Get Directions FROM:{/ts}&nbsp;<input type=hidden id=to value='{$location.displayAddress}'><input type=text id=from size=20>&nbsp;<a href=\"#\" onclick=\"gpopUp(); return false;\">&raquo; Go</a>";
      {/if}
      {literal}
      var address = "{/literal}{$location.address}{literal}";
      {/literal}
      {if $location.lat}
    var point  = new google.maps.LatLng({$location.lat},{$location.lng});
    var image = {if $location.image}'{$location.image|escape:'javascript'}'{else}null{/if};
    var icon = '{$location.icon|escape:'javascript'}';
           {literal}
                createMarker(map, point, data, image, icon);
                bounds.extend(point);
                {/literal}
      {/if}
  {/foreach}
        map.setCenter(bounds.getCenter());
        {if count($locations) gt 1}
            map.fitBounds(bounds);
            map.setMapTypeId(google.maps.MapTypeId.TERRAIN);
        {else}
            map.setZoom({$defaultZoom});
        {/if}
  {literal}
    }

    function createMarker(map, point, data, image, icon) {
        var marker = new google.maps.Marker({ position: point,
                                              map: map,
                                              icon: image
                                            });
        if (!image) {
          CRM.mapMarkerIcon(icon).then((markerImage) => {
            if (markerImage) {
              marker.setIcon({
                url: markerImage.url,
                scaledSize: new google.maps.Size(markerImage.width, markerImage.height),
                anchor: new google.maps.Point(markerImage.width / 2, markerImage.height)
              });
            }
          });
        }
        var infowindow = new google.maps.InfoWindow();
        google.maps.event.addListener(marker, 'click', function() { infowindow.setContent(data);
                                                                    infowindow.open(map,marker);
                                                                   });
    }

    function gpopUp() {
  var from   = document.getElementById('from').value;
  var to     = document.getElementById('to').value;
  var URL    = "https://maps.google.com/maps?saddr=" + from + "&daddr=" + to;
  day = new Date();
  id  = day.getTime();
  eval("page" + id + " = window.open(URL, '" + id + "', 'toolbar=0,scrollbars=0,location=0,statusbar=0,menubar=0,resizable=0,width=780,height=640,left = 202,top = 100');");
    }
</script>
{/literal}
<div id="google_map" style="width: {$width}; height: {$height}"></div>
