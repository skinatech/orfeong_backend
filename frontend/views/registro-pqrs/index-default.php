<?php
/**
 * Que es este módulo o Archivo
 *
 * Descripcion Larga
 *
 * @category     Gestion Documental
 * @package      Orfeo NG 
 * @subpackage   XXXX 
 * @author       Skina Technologies SAS (http://www.skinatech.com)
 * @license      Mixta <https://orfeolibre.org/inicio/licencia-de-orfeo-ng/>
 * @license      ./LICENSE.txt
 * @link         http://www.orfeolibre.org
 * @since        Archivo disponible desde la version 1.0.0
 *
 * @copyright    2023 Skina Technologies SAS
 */
use vova07\imperavi\Widget;
use kartik\file\FileInput;
use kartik\select2\Select2;
use yii\helpers\Html;
use yii\bootstrap\ActiveForm;
use kartik\depdrop\DepDrop;
use yii\helpers\Url;

$this->title = 'Registro Peticiones, Quejas, Reclamos, Sugerencias, Solicitud de Información pública y Denuncias';
$this->params['breadcrumbs'][] = $this->title;
?>

<link rel="stylesheet" href="<?= Yii::$app->request->baseUrl ?>/css/request_password.css">
<link rel="stylesheet" href="<?= Yii::$app->request->baseUrl ?>/css/Anexos.css">

<br />
<div class="wrapper" id="contenedor-form">

    <?php
    $form = ActiveForm::begin(['options' =>
    [
        'id' => 'form-pqrs',
        'enableAjaxValidation' => true,
        'enableClientValidation' => false,
        'options' => ['enctype' => 'multipart/form-data']
    ]]); ?>

        <div class="section-default hide-section">

            <div class="row form-group">
                <div class="col-3 col-sm-3 form-holder">
                    <label class=" pb-3">Nombre del Remitente</label>
                    <input type="hidden" name="idRemitente" id="idRemitente" value="<?=Yii::$app->user->identity->id?>" />
                    <?= $form->field($model_radicado, 'nombreRemitente')->textInput(['readonly' => true, 'value' => $user_detalles])->label(''); ?>
                </div>
                <div class="col-3 col-sm-3 form-holder">
                        <label class="pb-3">Servicio <span style="color:red;">*</span></label>
                        <?php echo $form->field($model_detalle_pqrs, 'idCgClasificacionPqrs')->widget(Select2::classname(), [
                                'data' => $listClasificacion,
                                'language' => 'es',
                                'options' => [
                                    'placeholder' => 'Seleccione un Servicio',
                                    'id' => 'idCgClasificacionPqrs',
                                    'onchange' =>
                                    '
                                        $.post( "' . urldecode(Yii::$app->urlManager->createUrl('/registro-pqrs/clasification?id=')) . '"+$(this).val(), function( data ) {
                                        $( "select#idTrdTipoDocumental" ).html( data );
                                        $("#idCgCausaRequerimientoPqrs option").remove();
                                        });
                                    '
                                ],
                                'pluginOptions' => [
                                    'allowClear' => false,
                                ],
                            ])->label('');
                        ?>
                </div>
                <div class="col-3 col-sm-3 form-holder">
                    <label class=" pb-3">Clasificación <span style="color:red;">*</span></label>
                    <?= $form->field($model_radicado, 'idTrdTipoDocumental')->widget(Select2::classname(), [
                            'data' => $list_tipos_documentales,
                            'language' => 'es',
                            'options' => [ 'placeholder' => 'Selecciona una Clasificación.', 'id' => 'idTrdTipoDocumental',
                                'onchange' =>
                                    '
                                        $.post( "' . urldecode(Yii::$app->urlManager->createUrl('/registro-pqrs/causa-requerimiento?id=')) . '"+$(this).val(), function( data ) {
                                        $("select#idCgCausaRequerimientoPqrs").html(data);

                                        });
                                    '
                            ],
                            'pluginOptions' => [
                                'allowClear' => false,
                            ],
                        ])->label('');
                    ?>
                </div>
                <div class="col-3 col-sm-3 form-holder">
                        <label class="pb-3">Categoría <span style="color:red;">*</span></label>
                        <?php echo $form->field($model_detalle_pqrs, 'idCgCausaRequerimientoPqrs')->widget(Select2::classname(), [
                                'data' => $listClasificacion2,
                                'language' => 'es',
                                'options' => [
                                    'placeholder' => 'Seleccione un Requerimiento',
                                    'id' => 'idCgCausaRequerimientoPqrs'
                                ],
                                'pluginOptions' => [
                                    'allowClear' => false,
                                ],
                            ])->label('');
                        ?>
                </div>
                <!-- <div class="col-4 col-sm-4 form-holder">
                        <label class="pb-3">Centro de Atención <span style="color:red;">*</span></label>
                        <?php /*echo $form->field($model_detalle_pqrs, 'idCgCentroAtencionPqrs')->widget(Select2::classname(), [
                                'data' => $listCentroAtencionPqrs,
                                'language' => 'es',
                                'options' => [
                                    'placeholder' => 'Selecciona un Centro de Antención',
                                    'id' => 'idCgCentroAtencionPqrs'
                                ],
                                'pluginOptions' => [
                                    'allowClear' => false,
                                ],
                            ])->label('');*/
                        ?>
                </div> -->
                <div class="col-3 col-sm-3 form-holder fechaEvento" style="display: none;">
                    <label class="pb-3">Fecha del Evento: <span style="color:red;">*</span></label>
                    <?= $form->field($model_detalle_pqrs, 'fechaEvento')->widget(\yii\jui\DatePicker::className(), [
                        // si estás usando bootstrap, la siguiente linea asignará correctamente el estilo del campo de entrada
                        'options' => [
                            'class' => 'form-control',
                        ],
                        'dateFormat' => 'yyyy-MM-dd',
                        // ... puedes configurar más propiedades del DatePicker aquí
                    ])->label('') ?>
                </div>

                <div class="col-12 col-sm-6 form-holder funcionario" style="display: none;">
                        <label class="pb-3">Nombre del servidor contra el cual se interpone la queja  </label>
                        <?= $form->field($model_detalle_pqrs, 'UserQueja')->textInput(['maxlength' => true, 'autofocus' => true]) ?>
                </div> 

                <div class="col-12 col-sm-6 form-holder unidadOrganizacional" style="display: none;">
                    <label for="" class="mb-3">Dependencia contra la cual se interpone el reclamo </label>
                    <?= $form->field($model_detalle_pqrs, 'Organizacion')->textInput(['maxlength' => true, 'autofocus' => true]) ?>
                </div>

                <!-- asuntoRadiRadicado -->
                <!--<div class="col-12 col-sm-12 form-holder"
                    <label class="pb-3">Asunto <span style="color:red;">*</span></label>
                    <?php // $form->field($model_radicado, 'asuntoRadiRadicado')->textInput(['maxlength' => true, 'required' => true])->label(''); ?>
                </div> -->
            </div>

            <div class="row form-group pt-3 pb-3">
                <div class=" col-12 col-sm-12 form-holder pb-3">
                    <label for="">Descripción de los Hechos <span style="color:red;">*</span>
                        <span onclick="CuerpoDocu()">
                            <i class="fas fa-exclamation-circle"></i>
                        </span>
                    </label>
                </div>

                <div class="col-12 col-sm-12 form-holder  mt-4">
                    <?= $form->field($model_radicado, 'asuntoRadiRadicado')->widget(Widget::className(), [
                            'settings' => [
                                'lang' => 'es',
                                'minHeight' => 100,
                                'plugins' => [
                                    'clips',
                                    'fullscreen',
                                ],
                                'clips' => [
                                    ['Lorem ipsum...', 'Lorem...'],
                                    ['red', '<span class="label-red">red</span>'],
                                    ['green', '<span class="label-green">green</span>'],
                                    ['blue', '<span class="label-blue">blue</span>'],
                                ],
                            ],
                        ])->label('');
                    ?>
                </div>
            </div>

            <div class="row form-group">
                <div class="col-12 col-sm-6 form-holder">
                    <label class="pb-3">Agregar Anexos</label>
                    <?= $form->field($model_anexos, 'agregar')->widget(Select2::classname(), [
                            'data' => [0 => 'NO', 10 => 'SI'],
                            'language' => 'es',
                            'options' => [
                                'id' => 'idAgregarAnexo', 
                                'onchange' => 'Anexos()',
                            ],
                            'pluginOptions' => [
                                'allowClear' => false,
                            ],
                        ]);
                    ?>
                </div>

                <!-- <div class="col-12 col-sm-6 form-holder">
                    <label class=" pb-3">Confidencialidad del documento</label>
                    <?php /*echo $form->field($model_anexos, 'publico')->widget(Select2::classname(), [
                            'data' => [0 => 'Privado', 10 => 'Publico'],
                            'value' => false,
                            'language' => 'es',
                            'options' => [
                                'readonly' => true,
                            ],
                            'pluginOptions' => [
                                'allowClear' => false,
                            ],
                        ]);*/
                    ?>
                </div> -->
            </div>

            <div id="AnexosList" class="row form-group  pb-3" style="display:none;">
                <div class=" col-12 col-sm-12 form-holder ">
                    <label for="">Anexos de la Solicitud</label>
                    <label for=""><b><h5 class="autoriza pb-4">Se Puede anexar soportes hasta un tamaño maximo de 20 MB</h4></b></label><br>             
                </div>
                <div class="col-12 col-sm-12 form-holder mt-4">
                    <?= $form->field($model_anexos, 'anexo[]')->widget(FileInput::classname(), [
                            'options' => ['multiple' => true, 'id' => 'anexo_files'],
                            'pluginOptions' => [
                                'allowedFileExtensions' => $exceptionFile,
                                'maxFileSize' => 20000,
                                'maxFileCount' => 10,
                                'autoReplace' => false,
                                'enableResumableUpload' => true,
                                'initialPreviewAsData' => true,
                                'showUpload' => false,
                                'overwriteInitial' => false,
                                'uploadUrl' => Url::to(['/registro-pqrs/cargar-documento']),
                            ]
                        ]) 
                    ?>
                    <label id="messange-error" class="div-has-error-anex"> </label>
                </div>
            </div>

            <div id="NotificacionesCorreo" class="row form-group">
                <?php
                if (yii::$app->user->identity['username']) {
                ?>
                    <div id="notificacionCorreo" class="col-12">
                        <div class="row form-group form-holder">
                            <!-- Pregunta Notificaciones -->
                            <div class="col-12 col-sm-4 form-holder">
                                <?= $form->field($model_radicado, 'autorizacionRadiRadicados')->widget(Select2::classname(), [
                                        'data' => ['10' => 'Correo Electrónico', '0' => 'Correo Físico'],
                                        'language' => 'es',
                                        'options' => [ 'placeholder' => 'Seleccione una opción...', 'id' => 'autorizacionRadiRadicados'],
                                        'pluginOptions' => [
                                            'allowClear' => false,
                                        ],
                                    ]);
                                ?>
                            </div>
                            <!-- Solicitar Correo Electronico si el usuario no registro uno -->
                            <div id="SolicitarCorreo" class="col-12 col-sm-8 form-holder" style="display:none;">
                                <label>
                                    <strong>Introduzca el correo electrónico por el que se enviaran de notificaciones</strong>
                                </label>
                                <input type="email" name="RadiDetallePqrsAnonimo[correoElectronicoCliente]" class="form-control" id="correoElectronicoCliente" value="<?php echo $CorreoElectronico; ?>">
                                <p id="messange-error-email" class="div-has-error-anex"></p>
                            </div>

                        </div>
                    </div>

                    <!-- Si el usuario indica que no autoriza el envio de correo se habilita para que se ingrese una dirección -->
                    <div id="notificacionFisica" style="display:none" class="col-12">
                        <hr />
                        <div class="row form-group form-holder">
                            <input type="hidden" name="mediorespuesta" id="mediorespuesta" value="0"/>
                            &nbsp;&nbsp;&nbsp;<h5 class="autoriza pb-5 ">A continuación valide la dirección de correspondencia a través de la cual autoriza el envío de notificaciones</h5>
                        </div>
                        <div class="row form-group">
                            <!-- País -->
                            <div class="col-12 col-sm-4 form-holder">
                                <label class=" pb-3">País</label>
                                <?= $form->field($model_anonima, 'idNivelGeografico1')->widget(Select2::classname(), [
                                        'data' => $list_paises,
                                        'value' => $model_anonima->idNivelGeografico1,
                                        'language' => 'es',
                                        'options' => [
                                            'placeholder' => 'Seleccione un país', 'id' => 'nivelGeografico1', 'value' => 1,
                                            'onchange' =>
                                            '
                                                $.post( "' . urldecode(Yii::$app->urlManager->createUrl('/site/nivel-geografico2&id=')) . '"+$(this).val(), function( data ) {
                                                $("select#Dep_id").html(data);
                                                $("#City_id option").remove();
                                                });
                                            '
                                        ],
                                        'pluginOptions' => [
                                            'allowClear' => false,
                                        ],
                                    ]);
                                ?>
                            </div>
                            <!-- Departamento -->
                            <div class="col-12 col-sm-4 form-holder">
                                <label class=" pb-3">Departamento</label>
                                <?= $form->field($model_anonima, 'idNivelGeografico2')->widget(Select2::classname(), [
                                        'data' => $list_departamentos,
                                        'value' => $model_anonima->idNivelGeografico2,
                                        'language' => 'es',
                                        'options' => [
                                            'placeholder' => 'Seleccione un departamento', 'id' => 'Dep_id', 'value' => 1,
                                            'onchange' =>
                                            '
                                                $.post( "' . urldecode(Yii::$app->urlManager->createUrl('/site/nivel-geografico3&id=')) . '"+$(this).val(), function( data ) {
                                                $( "select#City_id" ).html( data );
                                                });
                                            '
                                        ],
                                        'pluginOptions' => [
                                            'allowClear' => false,
                                        ],
                                    ]);
                                ?>
                            </div>
                            <!-- Ciudad - Municipio -->
                            <div class="col-12 col-sm-4 form-holder">
                                <label class=" pb-3">Ciudad - Municipio</label>
                                <?= $form->field($model_anonima, 'idNivelGeografico3')->widget(DepDrop::classname(), [
                                        'type' => DepDrop::TYPE_SELECT2,
                                        'data' => $list_ciudades,
                                        'value' => $model_anonima->idNivelGeografico3,
                                        'language' => 'es',
                                        'options' => [ 'id' => 'City_id', ],
                                        'pluginOptions'=> [
                                            'depends'=>['Dep_id'],
                                            'placeholder'=>'Seleccione una ciudad/municipio...',
                                            'url'=>Url::to(['/site/nivel-geografico-3'])
                                        ]
                                    ]);
                                ?>
                            </div>
                        </div>
                        <!--
                        Se relacionan campos del modelo de radicado a componentes del formulario exclusivamente
                        para poder referenciar los campos y asi poder insertar en la tabla de sgd_ciu_ciudadano los datos
                        de la dirección de correspondencia
                        -->
                        <div class="row form-group">
                            <div class="col-12 col-sm-12 form-holder">
                                <label for="radi_dire_corr">Dirección</label>
                            </div>
                            <div class="col-4">
                                <?= $form->field($model_anonima, 'dirCam1')->widget(Select2::classname(), [
                                        'data' => ['Calle' => 'Calle', 'Carrera' => 'Carrera', 'Diagonal' => 'Diagonal', 'Transversal' => 'Transversal', 'Avenida' => 'Avenida'],
                                        'value' => $model_anonima->dirCam1,
                                        'language' => 'es',
                                        'options' => [
                                            'id' => 'dirección',
                                            'placeholder' => 'Seleccione una',
                                            'class' => 'correspondencia'
                                        ],
                                        'pluginOptions' => [
                                            'allowClear' => false,
                                        ],
                                    ]);
                                ?>
                            </div>

                            <div class="col-2 p-0 correspondenia"> <?= $form->field($model_anonima, 'dirCam2')->textInput(['maxlength' => true, 'id'=>'radicado-radi_arch1', 'value' => $model_anonima->dirCam2]) ?> </div>
                            <div class="col-1 p-0 correspondenia"> <?= $form->field($model_anonima, 'dirCam3')->textInput(['readonly' => true, 'value' => $model_anonima->dirCam3]) ?></div>
                            <div class="col-1 p-0 correspondenia"> <?= $form->field($model_anonima, 'dirCam4')->textInput(['maxlength' => true, 'value' => $model_anonima->dirCam4]) ?> </div>
                            <div class="col-1 p-0 correspondenia"> <?= $form->field($model_anonima, 'dirCam5')->textInput(['maxlength' => true, 'value' => $model_anonima->dirCam5]) ?> </div>

                            <div class="col-3">
                                <?= $form->field($model_anonima, 'dirCam6')->widget(Select2::classname(), [
                                        'data' => ['Norte' => 'Norte', 'Sur' => 'Sur', 'Este' => 'Este', 'Oeste' => 'Oeste'],
                                        'value' => $model_anonima->dirCam6,
                                        'language' => 'es',
                                        'options' => [
                                            'placeholder' => 'Seleccione una',
                                            'class' => 'correspondenia'
                                        ],
                                        'pluginOptions' => [
                                            'allowClear' => false,
                                        ],
                                    ]);
                                ?>
                            </div>
                        </div>
                    </div>
                <?php
                } else {
                ?>
                    <div class="col-6">
                        <input type="email" name="correoElectronicoCliente" class="form-control" id="correoElectronicoCliente" value="<?=$correoRemitente?>">
                        <p id="messange-error-email" class="div-has-error-anex"></p>
                    </div>
                <?php
                }
                ?>
            </div>

            <?php
            if (yii::$app->user->identity['username']) {
            ?>
                <div class="row form-group col-12 pt-4">
                    <h5 class="autoriza pb-4">Al hacer clic en el botón (Enviar Solicitud), usted acepta la remisión de la PQRSD a la entidad (<b> <?php echo Yii::$app->params['cliente'] ?> </b>). Sus datos serán recolectados y tratados conforme con la Política de Tratamiento de Datos. En la opción consulta de PQRSD podrá verificar el estado de la respuesta. </h5> 
                </div>
            <?php
            }
            ?>

            <div class="pt-4 mt-3">
                <?php echo $form->field($model_radicado, 'reCaptcha')->widget(\kekaadrenalin\recaptcha3\ReCaptchaWidget::class) ?>
            </div>
            
            <div class="row">
                <div class="col-12">
                    <button type="button" class="btn btn-primary-orfeo center-block p-3 mt-4" style="display: block;" id="buttonvalidation">Enviar Solicitud</button>
                </div>
            </div>

        </div>

        <input type="hidden" name="envioData" value="true" />
        <input type="hidden" name="RegistroPqrs[tipoTramite]" value="<?= Yii::$app->params['formsRegistroPqrsText']['actionIndexDefault']; ?>" />

    <?php ActiveForm::end(); ?>
</div>

<!--================ VISOR DE DOCUMENTOS PDF =================-->

<!-- Visualizador Documentos-->
<button id="button_pdf" class="d-none" data-toggle="modal" data-target=".bd-example-modal-lg"></button>

<div class="modal fade bd-example-modal-lg" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel" aria-hidden="true" >
    <div class="modal-dialog modal-lg" style="transform: translate(0, 0%);">
        <div class="modal-content" style="height: 90vh;">
            <div class="modal-header">
                <h5 class="modal-title">Radicado N°: <b id="radicado_id_modal"></b></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <!-- <embed id="frameViewPdf" src="" frameborder = "0" width = "100%" height = "100%">          -->
            <iframe id='frameViewPdf' name="frameViewPdf" frameborder="0" style="width:100%; height:100%;" frameborder="0"></iframe>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
    var archivos = [];
    $(document).ready(function () {

        $("#idTrdTipoDocumental").change(function () {
            // otro genero
            if($("#idTrdTipoDocumental").val() == 1 || $("#idTrdTipoDocumental").val() == 2 || $("#idTrdTipoDocumental").val() == 4){
                $('.fechaEvento').show();
            } else {
                $('.fechaEvento').hide();
            }

            if($("#idTrdTipoDocumental").val() == 1) {
                $('.funcionario').show();
            } else {
                $('.funcionario').hide();
            }

            if($("#idTrdTipoDocumental").val() == 2) {
                $('.unidadOrganizacional').show();
            } else {
                $('.unidadOrganizacional').hide();
            }
        });

        $('#anexo_files').change(function () {
            $('#AnexosList').removeClass('has-success');
            $('#AnexosList').removeClass('has-error');
            $('#messange-error').html('');
        });

        $('#anexo_files').on('filebatchselected', function(event, files) {
            var inputArchivos = document.getElementById('anexo_files');
            for (var i=0; i<inputArchivos.files.length; i++) {
                archivos.push(inputArchivos.files[i]);
            }
        });

        $('#anexo_files').on('filecleared', function(event) {
            archivos = [];
        });

        $('#fileinput-remove-button').change(function () {
            $('#AnexosList').removeClass('has-success');
            $('#AnexosList').addClass('has-error');
            $('#messange-error').html('Este campo no puede estar vacío.');
        });

        $('#autorizacionRadiRadicados').change(function () {

            // buscar medio para dar respuestas al usuario
            $.ajax({
                url: '<?= Yii::$app->urlManager->createUrl('/registro-pqrs/seguimiento-via') ?>',
                type: 'post',
                data: {'seguimientoVia': $('#autorizacionRadiRadicados').val()},
                success: function (response)
                {
                    if ($('#autorizacionRadiRadicados').val() == 10) {
                        $('#notificacionFisica').hide();
                        $('#SolicitarCorreo').show();
                        $('#correoElectronicoCliente').prop('required',true);
                    } else if($('#autorizacionRadiRadicados').val() == 0){
                        $('#SolicitarCorreo').hide();
                        $('#notificacionFisica').show();
                        $('#Dep_id').prop('required',true);
                        $('#City_id').prop('required',true);
                        if ($('#Dep_id').val() === '') {
                        $('.field-Dep_id').removeClass('has-success');
                        $('.field-Dep_id').addClass('has-error');
                        $('#messange-error-Dep_id').html('Este campo no puede estar vacío.');
                        } 
                        if ($('#City_id').val() === '') {
                        $('.field-City_id').removeClass('has-success');
                        $('.field-City_id').addClass('has-error');
                        $('#messange-error-City_id').html('Este campo no puede estar vacío.');
                        } 
                    } else {
                        $('#notificacionFisica').hide();
                        $('#SolicitarCorreo').hide();
                        $('#Dep_id').prop('required',false);
                        $('#City_id').prop('required',false);
                        $('#correoElectronicoCliente').prop('required',false);
                    }

                },
                error: function ()
                {
                    console.log('internal server error');
                }
            });
        });

        //alertaInformativa();

        $('a[href*=\\#]').click(function() {
    
            if (location.pathname.replace(/^\//,'') == this.pathname.replace(/^\//,'')
                && location.hostname == this.hostname) {

                    var $target = $(this.hash);
                    $target = $target.length && $target || $('[name=' + this.hash.slice(1) +']');

                    if ($target.length) {

                        var targetOffset = $target.offset().top;
                        $('html,body').animate({scrollTop: targetOffset}, 1000);
                        return false;
                }
            }
        });
    });

    $('#email').on('change', function () {

        if ($('#email').val() === '') {

            $('.field-email').removeClass('has-success');
            $('.field-email').addClass('has-error');
            $('#messange-error-email').html('Este campo no puede estar vacío.');
        } else {

            $('.field-email').addClass('has-success');
            $('.field-email').removeClass('has-error');
            $('#messange-error-email').html('');
        }

    });

    $('#buttonvalidation').click(function() {
        var cont = 0;
        if ($('#idAgregarAnexo').val() == 10) {

            var Camposrequeridos = $(".file-input");

            if (Camposrequeridos.hasClass('file-input-ajax-new')) {

                $('#AnexosList').removeClass('has-success');
                $('#AnexosList').addClass('has-error');
                $('#messange-error').html('Este campo no puede estar vacío.');

                cont = 1;

            }

            if (Camposrequeridos.hasClass('has-error')) {

                $('#AnexosList').removeClass('has-success');
                $('#AnexosList').addClass('has-error');
                $('#messange-error').html('Formato de archivo incorrecto.');

                cont = 2;

            }
            if (cont == 0) {
                EnviarInformacion();
            }
        }

            if ($('#idAgregarAnexo').val() == 0) {               
                EnviarInformacion();
            }
    });
    function validacion() {
        

        return false;
    }

    function formValidacion() {

        setTimeout(() => {

            /* seleccionar las etiquetas "div" con clase="required" dentro de la clase "form1" */
            var Camposrequeridos = $(".form1 div.required");
            var verificador = 0;

            for (let index = 0; index < Camposrequeridos.length; index++) {
                // busca de los campos requeridos que se encuentre en estado has-success (class)
                if (Camposrequeridos[index].className.includes('has-success')) {
                    verificador = 1;
                } else {
                    verificador = 0;
                    break;
                }
            }

            if (verificador == 1) {
                // inactiva el boton de validacion del primer formulario
                $("#button-form1").hide();  
                // agrega el boton de completar formulario
                //$("#SubmitButton").show();
                // muestra el apartado de notificaciones
                $("#nivelGeografico1 option[value=1]").attr("selected", true);
                $('#downScroll').click(); // scroll down
            }

        }, 500);

    }

    function Anexos() {
        if ($('#idAgregarAnexo').val() == 10) {
            $('#AnexosList').show();
        } else {
            $('#AnexosList').hide();
        }
    }

    function alertaInformativa(){

        var dialog = bootbox.dialog({
            title: '<b class="alerta-informativa" > Ley 1755 de 2015: </b>',
            message: "Ley 1755 de 2015: Por medio de la cual se regula el Derecho Fundamental de Petición y se sustituye un título del Código de Procedimiento Administrativo y de lo Contencioso Administrativo. ",
            size: 'large',
            buttons: {
                // cancel: {
                //     label: "NO ACEPTO",
                //     className: 'btn-primary-orfeo',
                //     callback: function(){
                //         window.location.href = '<= //  Yii::$app->urlManager->createUrl('site/index') ?>';
                //     }
                // },
                ok: {
                    label: "ACEPTO",
                    className: 'btn-primary-orfeo',
                    callback: function(){

                    }
                }
            }
        });
    }

    function CuerpoDocu() {

        var dialog = bootbox.dialog({
            title: '<b class="alerta-informativa"> Descripcion de los hechos </b>',
            message: "Solo se debe ingresar la información de su solicitud, sin encabezado ni datos del remitente.",
            size: 'small',
            buttons: {
                // cancel: {
                //     label: "NO ACEPTO",
                //     className: 'btn-primary-orfeo',
                //     callback: function(){
                //         window.location.href = '<?= Yii::$app->urlManager->createUrl('site/index') ?>';
                //     }
                // },
                ok: {
                    label: "OK",
                    className: 'btn-primary-orfeo',
                    callback: function(){

                    }
                }
            }
        });
    }

    function previsualizacion() {

        var data = {
            nombreremitente: $('#radiradicadosform-nombreremitente').val(),
            idTrdTipoDocumental: $('#idTrdTipoDocumental').val(),
            asuntoradiradicado: $('#radiradicadosform-asuntoradiradicado').val(),
            observacionradiradicado: $('#radiradicadosform-observacionradiradicado').val(),
            idAgregarAnexo: $('#idAgregarAnexo').val(),
            idRemitente: $('#idRemitente').val(),
            autorizacionRadiRadicados: $('#autorizacionRadiRadicados').val(),
            idNivelGeografico1: $('#nivelGeografico1').val(),
            idNivelGeografico2: $('#Dep_id').val(),
            idNivelGeografico3: $('#City_id').val(),
            direccion: $('#dirección').val(),
            radicado_radi_arch1: $('#radicado-radi_arch1').val(),
            radidetallepqrsanonimo_dircam4: $('#radidetallepqrsanonimo-dircam4').val(),
            radidetallepqrsanonimo_dircam5: $('#radidetallepqrsanonimo-dircam5').val(),
            radidetallepqrsanonimo_dircam6: $('#radidetallepqrsanonimo-dircam6').val(),
            correoElectronicoCliente: $('#correoElectronicoCliente').val(),
        };

        $.ajax({
            url: '<?= Yii::$app->urlManager->createUrl('/site/previsualizacion-pdf') ?>',
            type: 'post',
            data: data,
            success: function (response)
            {
                response = JSON.parse(response);

                if(response['status']){

                    var file = response['file'];

                    $('#button_pdf').click();
                    $('#radicado_id_modal').html(response['numeroRadiRadicado']);
                    loadPdf(file['datafile']);

                }
            },
            error: function ()
            {
                console.log('internal server error');
            }
        });

    }

    function convertDataURIToBinary(base64) {
        var raw = window.atob(base64);
        var rawLength = raw.length;
        var array = new Uint8Array(new ArrayBuffer(rawLength));

        for (var i = 0; i < rawLength; i++) {
            array[i] = raw.charCodeAt(i);
        }
        return array;
    }

    function loadPdf(base64Document) {
        var pdfAsDataUri = base64Document;
        var pdfAsArray = convertDataURIToBinary(pdfAsDataUri);
        var url = '<?= Yii::$app->request->baseUrl ?>' + '/pdfViewJs/viewer.html?file=';

        var binaryData = [];
        binaryData.push(pdfAsArray);
        var dataPdf = window.URL.createObjectURL(new Blob(binaryData, {type: "application/pdf"}))
        document.getElementById('frameViewPdf').setAttribute('src', url + encodeURIComponent(dataPdf));  
    }

    function EnviarInformacion() {
        var formData = new FormData(document.getElementById("form-pqrs"));
        var nombresCampos = formData.getAll('Anexos[anexo][]');

        // Eliminar todos los archivos existentes
        for (var i = 0; i < nombresCampos.length; i++) {
            formData.delete('Anexos[anexo][]');
        }

        for (var i=0; i < archivos.length; i++) {
            formData.append('Anexos[anexo][]', archivos[i]);
        }

        fetch('index-default-save', {
                method: 'POST',
                body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.mensaje) {
                alert(data.mensaje);
            }
            window.location.href = data.url;
        })
        .catch(error => console.error('Error:', error));
    }
</script>

