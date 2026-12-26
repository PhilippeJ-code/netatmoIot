<?php

/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

if (!isConnect('admin')) {
    throw new Exception('{{401 - Accès non autorisé}}');
}

$plugin = plugin::byId('netatmoIot');
sendVarToJS('eqType', $plugin->getId());
$eqLogics = eqLogic::byType($plugin->getId());

$groupedEqLogics = [
    'home' => [],
    'room' => [],
    'module' => [],
];

foreach ($eqLogics as $eqLogic) {
    $type = (string) $eqLogic->getConfiguration('device_type', '');
    if ($type === 'home') {
        $groupedEqLogics['home'][] = $eqLogic;
    } elseif ($type === 'room') {
        $groupedEqLogics['room'][] = $eqLogic;
    } else {
        $groupedEqLogics['module'][] = $eqLogic;
    }
}

$sections = [
    'home' => ['label' => '{{Maisons}}', 'icon' => 'fas fa-home'],
    'room' => ['label' => '{{Pièces}}', 'icon' => 'fas fa-thermometer-half'],
    'module' => ['label' => '{{Modules physiques}}', 'icon' => 'fas fa-microchip'],
];
?>

<div class="row row-overflow">
    <div class="col-xs-12 eqLogicThumbnailDisplay">
        <legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
        <div class="eqLogicThumbnailContainer">
            <div class="cursor logoPrimary" id="bt_syncNetatmoIot">
                <i class="fas fa-sync-alt"></i>
                <br>
                <span>{{Synchroniser}}</span>
            </div>
            <div class="cursor logoSecondary" id="bt_refreshNetatmoIot">
                <i class="fas fa-redo"></i>
                <br>
                <span>{{Rafraîchir tout}}</span>
            </div>
            <div class="cursor logoSecondary" id="bt_healthNetatmoIot">
                <i class="fas fa-medkit"></i>
                <br>
                <span>{{Santé}}</span>
            </div>
            <div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
                <i class="fas fa-wrench"></i>
                <br>
                <span>{{Configuration}}</span>
            </div>
        </div>

        <legend><i class="fas fa-fire"></i> {{Mes équipements Netatmo Energy}}</legend>
        <?php if (count($eqLogics) === 0) : ?>
            <br>
            <div class="text-center" style="font-size:1.2em;font-weight:bold;">
                {{Aucun équipement Netatmo Energy trouvé. Connectez votre compte dans la Configuration puis cliquez sur "Synchroniser".}}
            </div>
        <?php else : ?>
            <div class="input-group" style="margin:5px;">
                <input class="form-control roundedLeft" placeholder="{{Rechercher}}" id="in_searchEqlogic" />
                <div class="input-group-btn">
                    <a id="bt_resetSearch" class="btn" style="width:30px"><i class="fas fa-times"></i></a>
                    <a class="btn roundedRight hidden" id="bt_pluginDisplayAsTable" data-coreSupport="1" data-state="0"><i class="fas fa-grip-lines"></i></a>
                </div>
            </div>

            <?php foreach ($sections as $groupKey => $meta) : ?>
                <?php if (count($groupedEqLogics[$groupKey]) === 0) { continue; } ?>
                <legend style="margin-top:15px;"><i class="<?php echo $meta['icon']; ?>"></i> <?php echo $meta['label']; ?> (<?php echo count($groupedEqLogics[$groupKey]); ?>)</legend>
                <div class="eqLogicThumbnailContainer">
                    <?php foreach ($groupedEqLogics[$groupKey] as $eqLogic) : ?>
                        <?php
                        $opacity = ($eqLogic->getIsEnable()) ? '' : 'disableCard';
                        $deviceType = (string) $eqLogic->getConfiguration('device_type', '');
                        ?>
                        <div class="eqLogicDisplayCard cursor <?php echo $opacity; ?>" data-eqLogic_id="<?php echo $eqLogic->getId(); ?>">
                            <img src="<?php echo htmlspecialchars($eqLogic->getImage(), ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($deviceType, ENT_QUOTES, 'UTF-8'); ?>" />
                            <br>
                            <span class="name"><?php echo $eqLogic->getHumanName(true, true); ?></span>
                            <span class="hiddenAsCard displayTableRight hidden">
                                <?php echo htmlspecialchars($deviceType, ENT_QUOTES, 'UTF-8'); ?>
                                <?php echo ($eqLogic->getIsVisible() == 1) ? '<i class="fas fa-eye" title="{{Équipement visible}}"></i>' : '<i class="fas fa-eye-slash" title="{{Équipement non visible}}"></i>'; ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="col-xs-12 eqLogic" style="display: none;">
        <div class="input-group pull-right" style="display:inline-flex;">
            <span class="input-group-btn">
                <a class="btn btn-sm btn-default eqLogicAction roundedLeft" data-action="configure"><i class="fas fa-cogs"></i><span class="hidden-xs"> {{Configuration avancée}}</span></a>
                <a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}</a>
                <a class="btn btn-sm btn-danger eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}</a>
            </span>
        </div>

        <ul class="nav nav-tabs" role="tablist">
            <li role="presentation"><a href="#" class="eqLogicAction" aria-controls="home" role="tab" data-toggle="tab" data-action="returnToThumbnailDisplay"><i class="fas fa-arrow-circle-left"></i></a></li>
            <li role="presentation" class="active"><a href="#eqlogictab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Équipement}}</a></li>
            <li role="presentation"><a href="#commandtab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-list"></i> {{Commandes}}</a></li>
        </ul>

        <div class="tab-content">
            <div role="tabpanel" class="tab-pane active" id="eqlogictab">
                <form class="form-horizontal">
                    <fieldset>
                        <div class="col-lg-6">
                            <legend><i class="fas fa-wrench"></i> {{Paramètres généraux}}</legend>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Nom de l'équipement}}</label>
                                <div class="col-sm-6">
                                    <input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display:none;" />
                                    <input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Nom de l'équipement}}" />
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Objet parent}}</label>
                                <div class="col-sm-6">
                                    <select id="sel_object" class="eqLogicAttr form-control" data-l1key="object_id">
                                        <option value="">{{Aucun}}</option>
                                        <?php
                                        $options = '';
                                        foreach ((jeeObject::buildTree(null, false)) as $object) {
                                            $options .= '<option value="' . $object->getId() . '">' . str_repeat('&nbsp;&nbsp;', $object->getConfiguration('parentNumber')) . $object->getName() . '</option>';
                                        }
                                        echo $options;
                                        ?>
                                    </select>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Catégorie}}</label>
                                <div class="col-sm-6">
                                    <?php
                                    foreach (jeedom::getConfiguration('eqLogic:category') as $key => $value) {
                                        echo '<label class="checkbox-inline">';
                                        echo '<input type="checkbox" class="eqLogicAttr" data-l1key="category" data-l2key="' . $key . '" />' . $value['name'];
                                        echo '</label>';
                                    }
                                    ?>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Options}}</label>
                                <div class="col-sm-6">
                                    <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" checked />{{Activer}}</label>
                                    <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" checked />{{Visible}}</label>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-6">
                            <legend><i class="fas fa-info-circle"></i> {{Informations Netatmo Energy}}</legend>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Type d'équipement}}</label>
                                <div class="col-sm-6">
                                    <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="device_type" readonly />
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Maison}}</label>
                                <div class="col-sm-6">
                                    <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="home_name" readonly />
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Home ID}}</label>
                                <div class="col-sm-6">
                                    <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="home_id" readonly />
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Pièce}}</label>
                                <div class="col-sm-6">
                                    <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="room_name" readonly />
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Room ID}}</label>
                                <div class="col-sm-6">
                                    <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="room_id" readonly />
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Module ID (MAC)}}</label>
                                <div class="col-sm-6">
                                    <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="module_id" readonly />
                                </div>
                            </div>
                            <div class="form-group netatmoIot-room-only" style="display:none;">
                                <label class="col-sm-4 control-label">{{Durée consigne manuelle (min)}}
                                    <sup><i class="fas fa-question-circle tooltips" title="{{Laisser vide pour utiliser la valeur globale du plugin. 0 = durée par défaut Netatmo.}}"></i></sup>
                                </label>
                                <div class="col-sm-4">
                                    <input type="number" min="0" max="1440" step="15" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="manual_duration" placeholder="{{Global}}" />
                                </div>
                            </div>
                            <div class="form-group netatmoIot-widget-only" style="display:none;">
                                <label class="col-sm-4 control-label">{{Widget dédié}}
                                    <sup><i class="fas fa-question-circle tooltips" title="{{Affiche le widget graphique dédié Netatmo (température de la pièce, consigne +/-, modes, état chaudière/chauffe, batterie et signal RF).}}"></i></sup>
                                </label>
                                <div class="col-sm-6">
                                    <label class="checkbox-inline">
                                        <input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="use_custom_widget" checked />{{Activer}}
                                    </label>
                                </div>
                            </div>
                        </div>
                    </fieldset>
                </form>
            </div>

            <div role="tabpanel" class="tab-pane" id="commandtab">
                <div class="table-responsive">
                    <table id="table_cmd" class="table table-bordered table-condensed">
                        <thead>
                            <tr>
                                <th class="hidden-xs" style="min-width:50px;width:70px;">ID</th>
                                <th style="min-width:200px;width:300px;">{{Nom}}</th>
                                <th style="min-width:120px;width:150px;">{{Type}}</th>
                                <th style="min-width:220px;">{{Options}}</th>
                                <th style="min-width:150px;">{{État}}</th>
                                <th style="min-width:100px;width:120px;">{{Actions}}</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
include_file('desktop', 'netatmoIot', 'js', 'netatmoIot');
include_file('core', 'plugin.template', 'js');
?>
