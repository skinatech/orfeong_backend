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

use yii\helpers\Html;
use yii\bootstrap\ActiveForm;
use frontend\models\Calificacion;


$this->title = 'Encuesta';
$this->params['breadcrumbs'][] = $this->title;

?>

<link rel="stylesheet" href="<?= Yii::$app->request->baseUrl ?>/css/request_password.css">
<link rel="stylesheet" href="<?= Yii::$app->request->baseUrl ?>/css/Anexos.css">
<br>

<div class="wrapper" id="contenedor-form" >

    <?php
    $form = ActiveForm::begin(['id' => 'form-signup', 'options' => ['onsubmit' => 'return validarSeleccion()']]);
    echo Html::hiddenInput('idClienteEncuesta', $idClienteEncuesta);
    echo Html::hiddenInput('idCgEncuesta', $CgEncuesta->idCgEncuesta);
    ?>

    <h3 class="Registro"><?php echo $CgEncuesta->nombreCgEncuesta; ?></h3>
    <div class="col-12 col-sm-12">
        
    <h6><?php echo $CgEncuesta->descriptionCgEncuesta; ?></h6>

    <?php  for($i=0; $i<count($preguntas); $i++) { $pregunta = $preguntas[$i]?>
        <div class="card" style="margin-top: 20px;">
            <div class="card-header">
                <h5 class="card-title"><?php echo $pregunta->preguntaCgEncuestaPregunta; if($pregunta->PrioridadCgEncuestaPregunta == 10) { ?><span style="color:red;">*</span> <?php } ?></h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <?php if($pregunta->TypeCgEncuestaPregunta == Yii::$app->params['TypeCgEncuestaPreguntaText']['multiple']){
                        foreach ($calificaciones as $calf) {
                            if ($calf->idCgEncuestaPregunta == $pregunta->idCgEncuestaPregunta) {?>
                                <div class="col-lg-4 col-md-4 col-sm-4 col-xs-4">
                                    <div class="row">
                                        <input type="checkbox" style="margin-left: 10px;" 
                                            value="<?php echo $calf->idCgEncuestaCalificacion;?>" 
                                            name="<?php echo $pregunta->preguntaCgEncuestaPregunta; ?>[]"
                                            onclick="handleRadioChange(event, '<?php echo $pregunta->idCgEncuestaPregunta; ?>', '<?php echo $pregunta->calCgEncuestaPregunta; ?>')"
                                            <?php if ($pregunta->PrioridadCgEncuestaPregunta == 10) { ?> data-required="true"<?php } ?>>
                                        <label for="<?php echo $pregunta->idCgEncuestaPregunta; ?>" class="checkbox-label" style="margin-left: 10px;"> <?php echo $calf->calCgEncuestaCalificacion; ?></label>
                                    </div>
                                </div>
                    <?php }}} else if($pregunta->TypeCgEncuestaPregunta == Yii::$app->params['TypeCgEncuestaPreguntaText']["abierta"]){ ?>
                        <div class="col-lg-12 col-md-12 col-sm-4 col-xs-4">
                            <textarea name="<?php echo $pregunta->preguntaCgEncuestaPregunta; ?>" 
                                placeholder="Asignar calificacion" 
                                <?php if ($pregunta->PrioridadCgEncuestaPregunta == 10) { ?> data-required="true" <?php } ?>></textarea>
                        </div>
                    <?php } else { 
                        foreach ($calificaciones as $calf) {
                            if ($calf->idCgEncuestaPregunta == $pregunta->idCgEncuestaPregunta) {?>
                                <div class="col-lg-4 col-md-4 col-sm-4 col-xs-4">
                                    <div class="row">
                                        <input type="radio" style="margin-left: 10px;" 
                                            value="<?php echo $calf->idCgEncuestaCalificacion;?>" 
                                            name="<?php echo $pregunta->preguntaCgEncuestaPregunta; ?>" 
                                            onclick="handleRadioChange(event, '<?php echo $pregunta->idCgEncuestaPregunta; ?>', '<?php echo $pregunta->calCgEncuestaPregunta; ?>')"
                                            <?php if ($pregunta->PrioridadCgEncuestaPregunta == 10) { ?> data-required="true" <?php } ?>>
                                        <label for="<?php echo $pregunta->idCgEncuestaPregunta; ?>" class="radio-label" style="margin-left: 10px;"> <?php echo $calf->calCgEncuestaCalificacion; ?></label>
                                    </div>
                                </div>
                    <?php }}} ?>
                    
                </div>
                <?php while($pregunta->sectionCgEncuestaPregunta == Yii::$app->params['estadosTablaControlAccesoNumber']['Activo']) { 
                    $id = $pregunta->idCgEncuestaPregunta; $i++; $pregunta = $preguntas[$i] ?>
                    <div class="<?php echo $id;?>" style="display: none; margin-left: 10px; margin-top: 20px;">
                        <div class="row">
                            <h5 class="card-title"><?php echo $pregunta->preguntaCgEncuestaPregunta; if($pregunta->PrioridadCgEncuestaPregunta == 10) { ?><span style="color:red;">*</span> <?php } ?></h5>
                        </div>
                        <div class="row">
                            <?php if($pregunta->TypeCgEncuestaPregunta == Yii::$app->params['TypeCgEncuestaPreguntaText']['multiple']){
                                foreach ($calificaciones as $calf) {
                                    if ($calf->idCgEncuestaPregunta == $pregunta->idCgEncuestaPregunta) {?>
                                        <div class="col-lg-4 col-md-4 col-sm-4 col-xs-4">
                                            <div class="row">
                                                <input type="checkbox" style="margin-left: 10px;" 
                                                    value="<?php echo $calf->idCgEncuestaCalificacion;?>" 
                                                    name="<?php echo $pregunta->preguntaCgEncuestaPregunta; ?>[]" 
                                                    onclick="handleRadioChange(event, '<?php echo $pregunta->idCgEncuestaPregunta; ?>', '<?php echo $pregunta->calCgEncuestaPregunta; ?>')"
                                                    <?php if ($pregunta->PrioridadCgEncuestaPregunta == 10) { ?> data-required="true" <?php } ?>>
                                                <label for="<?php echo $pregunta->idCgEncuestaPregunta; ?>" class="checkbox-label" style="margin-left: 10px;"> <?php echo $calf->calCgEncuestaCalificacion; ?></label>
                                            </div>
                                        </div>
                            <?php }}} else if($pregunta->TypeCgEncuestaPregunta == Yii::$app->params['TypeCgEncuestaPreguntaText']["abierta"]){ ?>
                                <div class="col-lg-12 col-md-12 col-sm-4 col-xs-4">
                                    <textarea name="<?php echo $pregunta->preguntaCgEncuestaPregunta; ?>" 
                                        placeholder="Asignar calificacion"
                                        <?php if ($pregunta->PrioridadCgEncuestaPregunta == 10) { ?> data-required="true" <?php } ?>></textarea>
                                </div>
                            <?php } else { 
                                foreach ($calificaciones as $calf) { 
                                    if ($calf->idCgEncuestaPregunta == $pregunta->idCgEncuestaPregunta) {?>
                                        <div class="col-lg-4 col-md-4 col-sm-4 col-xs-4">
                                            <div class="row">
                                                <input type="radio" style="margin-left: 10px;" 
                                                    value="<?php echo $calf->idCgEncuestaCalificacion;?>" 
                                                    name="<?php echo $pregunta->preguntaCgEncuestaPregunta; ?>" 
                                                    onclick="handleRadioChange(event, '<?php echo $pregunta->idCgEncuestaPregunta; ?>', '<?php echo $pregunta->calCgEncuestaPregunta; ?>')"
                                                    <?php if ($pregunta->PrioridadCgEncuestaPregunta == 10) { ?> data-required="true" <?php } ?>>
                                                <label for="<?php echo $pregunta->idCgEncuestaPregunta; ?>" class="radio-label" style="margin-left: 10px;"> <?php echo $calf->calCgEncuestaCalificacion; ?></label>
                                            </div>
                                        </div>
                            <?php }}} ?>
                        </div>
                    </div>
                <?php } ?>
            </div>
        </div>
    <?php } ?>

    <div class="container-login100-form-btn" style="margin-top: 20px;">
        <?= Html::submitButton('Enviar encuesta', ['class' => 'btn btn-warning', 'name' => 'login-button']) ?>
    </div>  
    
    </div>

    <?php ActiveForm::end(); ?>
</div>

<script>
    function toggleInput(preguntaId, show) {
        const inputField = document.getElementById('input-' + preguntaId);
        inputField.style.display = show ? 'block' : 'none';
    }
        
    function handleRadioChange(event, preguntaId, action) {
        const showInput = event.target.value === '0';
        if (event.target.value === action) {
            $('.' + preguntaId).show();
        } else {
            $('.' + preguntaId).hide();
        }
        toggleInput(preguntaId, showInput);
    }

    function validarSeleccion() {
        let requiredElements = document.querySelectorAll('[data-required="true"]');
        let valid = true;

        requiredElements.forEach(element => {
            if (element.type === 'radio' || element.type === 'checkbox') {
                let name = element.name;
                let inputs = document.querySelectorAll(`[name="${name}"]`);
                let checked = Array.from(inputs).some(input => input.checked);
                if (!checked) {
                    valid = false;
                    element.closest('.card').style.borderColor = 'red';
                } else {
                    element.closest('.card').style.borderColor = '';
                }
            } else if (element.type === 'textarea') {
                if (element.value.trim() === '') {
                    valid = false;
                    element.style.borderColor = 'red';
                } else {
                    element.style.borderColor = '';
                }
            }
        });

        if (!valid) {
            alert('Por favor, responda todas las preguntas requeridas.');
        }
        return valid;
    }
</script>

