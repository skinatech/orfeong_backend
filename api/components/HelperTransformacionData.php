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

namespace api\components;

use Yii;
use api\models\Clientes;
use api\models\ClientesCiudadanosDetalles;
use api\models\NivelGeografico1;
use api\models\NivelGeografico2;
use api\models\NivelGeografico3;
use api\models\CgGeneralBasesDatos;
use api\models\CgGeneroPqrs;
use api\models\CgRangoEdadPqrs;
use api\models\CgGrupoEtnicoPqrs;
use api\models\CgGrupoInteresPqrs;
use api\models\CgEscolaridadPqrs;
use api\models\OcrDatos;
use api\models\Roles;
use api\models\CgProveedores;
use api\models\CgTiposRadicados;
use api\models\ngConfigs;
use api\models\CgEstados;
use api\models\GdTrdDependencias;
use api\models\CgRegionales;
use api\models\GdTrd;
use api\models\GdTrdSeries;
use api\models\GdTrdSubseries;
use api\models\GdTrdTiposDocumentales;
use api\models\UserDetalles;
use common\models\User;
use api\models\RadiRadicados;
use api\models\CgMediosRecepcion;
use api\models\CgGeneral;
use api\models\RadiRemitentes;
use api\models\RadiResponsables;
use api\models\RadiRadicadosAsociados;
use api\models\RadiLogRadicados;
use api\models\CgTransaccionesRadicados;
use api\models\CgTransaccionMigracion;
use api\models\RadiDocumentosPrincipales;
use api\models\RadiDocumentos;
use api\models\RadiInformados;
use api\models\GdExpedientes;
use api\models\GaPrestamos;
use api\models\GaHistoricoPrestamo;
use api\models\GdExpedientesInclusion;
use api\models\RadiEnvios;
use api\models\RadiRadicadoAnulado;
use api\models\RadiAgendaRadicados;
use api\models\Log;
use api\modules\version1\controllers\configuracionApp\ConfiguracionGeneralController;
use api\modules\version1\controllers\gestionDocumental\ExpedientesController;

/**
 * Clase que contiene funciones utilizadas para la transformación de la data
 */
class HelperTransformacionData
{
    public static function configuracionmigracion()
    {
        $modelCgGeneralBasesDatos = CgGeneralBasesDatos::find()
            ->where(['dbnameCgGeneralBasesDatos' => 'orfeodb_cpe'])
            ->andWhere(['estadoCgGeneralBasesDatos' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]) 
            ->andWhere(['tipoCgGeneralBasesDatos' => Yii::$app->params['tipoCgGeneralBasesDatos']['migracion']])
            ->one();

        return $modelCgGeneralBasesDatos;
    }

    /** 
     * Procesa migración de tablas parametrización nivelgeografico2, nivelgeografico3 y nivelgeografico1
     * genero_pqrs, rango_edades_pqrs y tipo_poblacion_pqrs 
     **/
    public static function procesamientoDatosParametrizacion()
    {
        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);
        $versionSO =  SELF::configuracionmigracion();
        $errores[] = array();

        # Tablas nivelgeografico2, nivelgeografico3 y nivelgeografico1
        # Consultamos las diferentes tablas de sgd_def_paises, municipio, departamento
        $departamento = $conexionOrfeo38->createCommand("SELECT dpto_codi, dpto_nomb FROM departamento");
        $municipio = $conexionOrfeo38->createCommand("SELECT muni_codi, dpto_codi, muni_nomb, id_pais FROM municipio");
        $sgd_def_paises = $conexionOrfeo38->createCommand("SELECT id_pais, nombre_pais FROM sgd_def_paises");

        # Tablas genero_pqrs, rango_edades_pqrs, tipo_poblacion_pqrs, grupo_interes
        # Consultamos las diferentes tablas de genero_pqrs, tipo_poblacion_pqrs, grupo_interes
        // $genero_pqrs = $conexionOrfeo38->createCommand("SELECT * FROM genero_pqrs");
        // $tipo_poblacion_pqrs = $conexionOrfeo38->createCommand("SELECT * FROM tipo_poblacion_pqrs");
        // $nivel_academico_pqrs = $conexionOrfeo38->createCommand("SELECT * FROM nivel_academico_pqrs");

        # Tablas sgd_fenv_frmenvio
        # Consultamos las diferentes tablas de sgd_fenv_frmenvio
        $sgd_fenv_frmenvio = $conexionOrfeo38->createCommand("SELECT * FROM sgd_fenv_frmenvio");

        # Tablas sgd_trad_tiporad
        # Consultamos las diferentes tablas de sgd_trad_tiporad
        $sgd_trad_tiporad = $conexionOrfeo38->createCommand("SELECT * FROM sgd_trad_tiporad");

        // return $genero_pqrs->getRawSql().'<br>'.$tipo_poblacion_pqrs->getRawSql().'<br>'.$nivel_academico_pqrs->getRawSql().'<br>'.$sgd_fenv_frmenvio->getRawSql().'<br>'.$sgd_trad_tiporad->getRawSql();

        try {

            # Evalua e inserta en la tabla nivelgeografico1 
            $resultsgd_def_paises = $sgd_def_paises->queryAll();
            if($resultsgd_def_paises){
                foreach($resultsgd_def_paises as $valPais) {
                    $modelPaises = NivelGeografico1::findOne(['nomNivelGeografico1' => $valPais['nombre_pais']]);
                    if($modelPaises && $modelPaises->homologacionNivelGeografico1 == null){
                        $modelPaises->homologacionNivelGeografico1 = $valPais['id_pais'];
                        $modelPaises->save();
                    }                 
                }
            }

            # Evalua e inserta en la tabla nivelgeografico2
            $resultdepartamento = $departamento->queryAll();
            if($resultdepartamento){
                foreach($resultdepartamento as $valDepartamento) {
                    $modelDepartamento = NivelGeografico2::find()->where(['nomNivelGeografico2' => ucwords(strtolower($valDepartamento['dpto_nomb']))])->one();                    
                    if($modelDepartamento && $modelDepartamento->homologacionNivelGeografico2 == 0){
                        $modelDepartamento->homologacionNivelGeografico2 = $valDepartamento['dpto_codi'];
                        $modelDepartamento->save();                        
                    }                  
                }
            }

            # Evalua e inserta en la tabla nivelgeografico3 toca validar que los registros que no se pudieron homologar se solucione de otra forma
            $resultmunicipio = $municipio->queryAll();
            if($resultmunicipio){
                foreach($resultmunicipio as $valMunicipio) {
                    $modelMunicipio = NivelGeografico3::findOne(['nomNivelGeografico3' => ucwords(strtolower($valMunicipio['muni_nomb']))]);
                    if($modelMunicipio && $modelMunicipio->homologacionNivelGeografico3 == 0){
                        $modelMunicipio->homologacionNivelGeografico1 = $valMunicipio['id_pais'];
                        $modelMunicipio->homologacionNivelGeografico2 = $valMunicipio['dpto_codi'];
                        $modelMunicipio->homologacionNivelGeografico3 = $valMunicipio['muni_codi'];
                        $modelMunicipio->save();                        
                    }                  
                }
            }

            ########
            # Parametrización de configuración incial del sistema
            # Evalua e inserta en la tabla tipo_poblacion_pqrs
            /*$resulttipo_poblacion_pqrs = $tipo_poblacion_pqrs->queryAll();
            if($resulttipo_poblacion_pqrs){
                foreach($resulttipo_poblacion_pqrs as $valGrupoEtnico) {

                    # se busca primero si el grupo etnico existe, si es asi se actualiza la homologación, sino existe se procede a crear el registro
                    $modelGrupoEtnico = CgGrupoEtnicoPqrs::find()->where("nombreCgGrupoEtnicoPqrs like '%".$valGrupoEtnico['tipo_p_pqrs']."%'")->one();        
                    if(is_null($modelGrupoEtnico)){
                        $modelGrupoEtnicoNew = new CgGrupoEtnicoPqrs;
                        $modelGrupoEtnicoNew->nombreCgGrupoEtnicoPqrs = $valGrupoEtnico['tipo_p_pqrs'];                        
                        $modelGrupoEtnicoNew->homologacionCgGrupoEtnicoPqrs = $valGrupoEtnico['id_tp_pqrs'];
                        $modelGrupoEtnicoNew->save();
                    }
                    else{
                        $modelGrupoEtnico->homologacionCgGrupoEtnicoPqrs = $valGrupoEtnico['id_tp_pqrs'];
                        $modelGrupoEtnico->save();                     
                    }                
                }
            }

            # Evalua inserta en la tabla nivel_academico_pqrs
            $resultnivel_academico_pqrs = $nivel_academico_pqrs->queryAll();
            if($resultnivel_academico_pqrs){
                foreach($resultnivel_academico_pqrs as $valNivelAcademico) {

                    # se busca primero si el nivel_academico_pqrs existe, si es asi se actualiza la homologación, sino existe se procede a crear el registro
                    $modelNivelAcademico = cgEscolaridadPqrs::find()->where("nombreCgEscolaridadPqrs like '%".$valNivelAcademico['descripcion_nivel_acad_pqrs']."%'")->one(); 
                    if(!$modelNivelAcademico){
                        $modelNivelAcademicoNew = new cgEscolaridadPqrs;
                        $modelNivelAcademicoNew->nombreCgEscolaridadPqrs = $valNivelAcademico['descripcion_nivel_acad_pqrs'];
                        $modelNivelAcademicoNew->homologacionCgEscolaridadPqrs = $valNivelAcademico['id_nivel_acad_pqrs'];
                        $modelNivelAcademicoNew->save();
                    }
                    else{
                        $modelNivelAcademico->homologacionCgEscolaridadPqrs	 = $valNivelAcademico['id_nivel_acad_pqrs'];  
                        $modelNivelAcademico->save();                    
                    }                
                }
            }*/

            # Evalua e inserta en la tabla sgd_fenv_frmenvio
            $resultsgd_fenv_frmenvio = $sgd_fenv_frmenvio->queryAll();
            if($resultsgd_fenv_frmenvio){
                foreach($resultsgd_fenv_frmenvio as $valFormaEnvio) {

                    # se busca primero si el CgProveedores existe, 
                    $modelFormaEnvio = CgProveedores::find()->where("nombreCgProveedor like '%".$valFormaEnvio['sgd_fenv_descrip']."%'")->one();
                    if(!$modelFormaEnvio){
                        $modelFormaEnvioNew = new CgProveedores;
                        $modelFormaEnvioNew->nombreCgProveedor = $valFormaEnvio['sgd_fenv_descrip'];
                        $modelFormaEnvioNew->homologacionCgProveedores = $valFormaEnvio['sgd_fenv_codigo'];

                        if(!$modelFormaEnvioNew->save()){
                            return $modelFormaEnvioNew->getErrors();
                            //die();
                        }
                    }
                    else{
                        $modelFormaEnvio->homologacionCgProveedores = $valFormaEnvio['sgd_fenv_codigo'];
                        $modelFormaEnvio->save();  
                    }              
                }
            }

            # Evalua e inserta en la tabla sgd_trad_tiporad                         
            $resultsgd_trad_tiporad = $sgd_trad_tiporad->queryAll();
            if($resultsgd_trad_tiporad){
                foreach($resultsgd_trad_tiporad as $valTipoRadi) { 
                    
                    // Se valida si el tipo de radicado es PQRS para procesarlo y tomar solo cierta parte de la cadana para buscarlo en OrfeoNg                    
                    $substrDocTipoPqr = substr($valTipoRadi['sgd_trad_descr'], 0, 3);
                    if($substrDocTipoPqr == 'pqr' || $substrDocTipoPqr == 'Pqr' || $substrDocTipoPqr == 'PQR'){
                        $valTipoRadi['sgd_trad_descr'] = $substrDocTipoPqr;
                    }

                    $modelCgTiposRadicados = CgTiposRadicados::find()->where("nombreCgTipoRadicado like '%".ucwords(strtolower($valTipoRadi['sgd_trad_descr']))."%'")->one();
                    if(!$modelCgTiposRadicados){
                        $modelCgTiposRadicadosNew = new CgTiposRadicados;
                        $modelCgTiposRadicadosNew->codigoCgTipoRadicado = $valTipoRadi['sgd_trad_codigo'];
                        $modelCgTiposRadicadosNew->nombreCgTipoRadicado = strtoupper($valTipoRadi['sgd_trad_descr']);
                        $modelCgTiposRadicadosNew->unicoRadiCgTipoRadicado = 10;
                        $modelCgTiposRadicadosNew->save();
                    }
                    else{
                        $modelCgTiposRadicados->codigoCgTipoRadicado = $valTipoRadi['sgd_trad_codigo'];
                        $modelCgTiposRadicados->save();                  
                    }              
                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
                ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas Clientes y ClientesCiudadanosDetalles 
     **/
    public static function procesamientoDatosClientesBodega()
    {

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);
        $versionSO =  SELF::configuracionmigracion();

        # Tablas Clientes y ClientesCiudadanosDetalles
        # Consultamos las diferentes tablas de bodega_empresas
        $bodega_empresas = "SELECT identificador_empresa as codigo, be.nombre_de_la_empresa as nombreCliente, be.nombre_rep_legal as primerApellidoCliente, '' as segundoApellidoCliente, be.nit_de_la_empresa as numeroDocumentoCliente, be.email as correoElectronicoCliente, be.direccion as direccionCliente, be.telefono_1 as telefonoCliente, cast(be.codigo_del_departamento AS numeric) as idNivelGeografico2, cast(be.codigo_del_municipio AS numeric) as idNivelGeografico3, be.id_pais as idNivelGeografico1, be.activa as estadoCliente, '1' as idTipoPersona, 'bodega' as tabla FROM bodega_empresas be order by identificador_empresa asc";
        $unionSql = $conexionOrfeo38->createCommand("$bodega_empresas");

        try {      

            # Evalua e inserta en la tabla clientes
            $resultConsultaOrfeo38Index = $unionSql->queryAll();
            if($resultConsultaOrfeo38Index){

                foreach($resultConsultaOrfeo38Index as $val) {
                    
                    $modelCliente = Clientes::find()
                                    ->where(['numeroDocumentoCliente' => trim($val['numerodocumentocliente'])])
                                    ->orWhere(['homologacionCodiBogClientes' => $val['codigo']]);
                    $modelCliente = $modelCliente->one();

                    if(!$modelCliente or is_null($modelCliente)){

                        if(strlen($val['numerodocumentocliente']) < 15){
                   
                            # SI el numero de identidad tiene un - quiere decir que es una persona juridica y no se debe dividir
                            # se hace este tratamiento para guardar la información de la estructura de OrfeoNG, esto solo aplica para persona natural
                            $strposDoc = strpos($val['numerodocumentocliente'], '-');  
                            if ($strposDoc === false) {

                                // Si llega información del nombre del cliente se procesa y se aplica el explode
                                if($val['nombrecliente'] != ''){

                                    if($val['idtipopersona'] == 1){
                                        $nombreCliente = $val['nombrecliente'];
                                        $segundoNombreCliente = '';
                                    }else{

                                        $explodeCliente = explode(' ', $val['nombrecliente']);
                                        if(count($explodeCliente) == 1){
                                            $nombreCliente = $explodeCliente[0];
                                            $segundoNombreCliente = '--';
                                        }
                                        elseif(count($explodeCliente) >= 2){
                                            $nombreCliente = $explodeCliente[0];
                                            $segundoNombreCliente = $explodeCliente[1];
                                        }
                                        
                                    }                                    
                                    
                                }else{
                                    $nombreCliente = '--';
                                    $segundoNombreCliente = '--';
                                }

                                // Se evalua el apellido para saber si tiene información y si es asi, se hace un explode para separar los datos
                                if($val['primerapellidocliente'] != ''){

                                    $primerapellidoclienteExplode = explode(' ', $val['primerapellidocliente']);

                                    if(count($primerapellidoclienteExplode) == 1){
                                        $primerApellidoCliente = $primerapellidoclienteExplode[0];
                                        $segundoApellidoCliente = '--';
                                    }
                                    elseif(count($primerapellidoclienteExplode) == 2){
                                        $primerApellidoCliente = $primerapellidoclienteExplode[0];
                                        $segundoApellidoCliente = $primerapellidoclienteExplode[1];
                                    }
                                    elseif(count($primerapellidoclienteExplode) >= 3){

                                        if($primerapellidoclienteExplode[2] != ''){
                                            $primerApellidoCliente = $primerapellidoclienteExplode[0];
                                            $segundoApellidoCliente = $primerapellidoclienteExplode[2];
                                        }else{
                                            $primerApellidoCliente = $primerapellidoclienteExplode[0];
                                            $segundoApellidoCliente = $primerapellidoclienteExplode[1];
                                        }                                  
                                    }
                                    
                                }else{
                                    $primerApellidoCliente = '';
                                    $segundoApellidoCliente = '--';
                                }                

                                $val['nombrecliente'] = $nombreCliente;
                                $val['primerapellidocliente'] = $primerApellidoCliente;
                                $val['segundoapellidocliente'] = $segundoApellidoCliente;
                                $val['segundonombrecliente'] = $segundoNombreCliente;
                                $val['idtipopersona'] = Yii::$app->params['tipoPersonaText']['personaJuridica'];
                            }
                            else{ 
                                $val['segundonombrecliente'] = null; 
                            }

                            // si es anonimo no se hace ningun proceso porque ya existe en OrfeoNg
                            if($val['nombrecliente'] != 'ANONIMO'){                                                     

                                $configGeneral = ConfiguracionGeneralController::generalConfiguration();
                                $numeroDocConsecutivo = $configGeneral['data']['iniConsClienteCgGeneral'] + 1;
                                $numeroDocConsecutivo = str_pad($numeroDocConsecutivo,11,'0', STR_PAD_LEFT);

                                $modelClienteNew = new Clientes();
                                $modelClienteNew->nombreCliente = $val['nombrecliente'] != '' ? trim($val['nombrecliente']) : 'sin información';                        
                                $modelClienteNew->segundoNombreCliente = $val['segundonombrecliente'] != '' ? trim($val['segundonombrecliente']) : 'sin información';
                                $modelClienteNew->primerApellidoCliente = $val['primerapellidocliente'] != '' ? trim($val['primerapellidocliente']) : 'sin información';                     
                                $modelClienteNew->segundoApellidoCliente = $val['segundoapellidocliente'] != '' ? trim($val['segundoapellidocliente']) : 'sin información';
                                $modelClienteNew->numeroDocumentoCliente = $val['numerodocumentocliente'] != '' ? trim($val['numerodocumentocliente']) : (string) $numeroDocConsecutivo;
                                $modelClienteNew->correoElectronicoCliente = $val['correoelectronicocliente'] != '' ? trim($val['correoelectronicocliente']) : 'sin correo';                        
                                $modelClienteNew->direccionCliente = $val['direccioncliente'] != '' ? trim($val['direccioncliente']) : 'sin dirección';
                                $modelClienteNew->telefonoCliente = $val['telefonocliente'] != '' ? trim($val['telefonocliente']) : 'sin información';
                                $modelClienteNew->idTipoPersona = $val['idtipopersona']; 
                                
                                # Para los municipios, departamentos y paises se hace una homologación agregando en orfeoNG el id del orfeo tradicional
                                # para que con este proceso se obtenga información de equivalencia
                                $modelNivelGeografico1 = NivelGeografico1::findOne(['homologacionNivelGeografico1' => $val['idnivelgeografico1']]);
                                $modelNivelGeografico2 = NivelGeografico2::findOne(['homologacionNivelGeografico2' => $val['idnivelgeografico2']]);
                                $modelNivelGeografico3 = NivelGeografico3::find()->where('homologacionNivelGeografico1='.$val['idnivelgeografico1'].' and homologacionNivelGeografico2='.$val['idnivelgeografico2'].' and homologacionNivelGeografico3='.$val['idnivelgeografico3'])->one();

                                $configNivelGeograficoPais = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoPais'])->value;
                                $configNivelGeograficoPaisExplode = explode('|', $configNivelGeograficoPais);
                                $configNivelGeograficoDepartamento = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoDepartamento'])->value;
                                $configNivelGeograficoDepartamentoExplode = explode('|', $configNivelGeograficoDepartamento);
                                $configNivelGeograficoMunicipio = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoMunicipio'])->value;
                                $configNivelGeograficoMunicipioExplode = explode('|', $configNivelGeograficoMunicipio);

                                $modelClienteNew->idNivelGeografico2 = isset($modelNivelGeografico2->nivelGeografico2) ? $modelNivelGeografico2->nivelGeografico2 : $configNivelGeograficoDepartamentoExplode[0];
                                $modelClienteNew->idNivelGeografico3 = isset($modelNivelGeografico3->nivelGeografico3) ? $modelNivelGeografico3->nivelGeografico3 : $configNivelGeograficoMunicipioExplode[0];
                                $modelClienteNew->idNivelGeografico1 = isset($modelNivelGeografico1->nivelGeografico1) ? $modelNivelGeografico1->nivelGeografico1 : $configNivelGeograficoPaisExplode[0];
                                
                                // Validamos cual tabla es la que se esta procesando para asi poder guardar el codigo
                                $modelClienteNew->homologacionCodiBogClientes = $val['codigo'];
                                
                                // dd($modelClienteNew);

                                if(!$modelClienteNew->save()){
                                    return $modelClienteNew->getErrors();
                                    //die();
                                }
                            }
                            else{
                                $modelClienteUpdate = Clientes::findOne(['numeroDocumentoCliente' => '1111111111111']);
                                $modelClienteUpdate->homologacionCodiBogClientes = $val['codigo'];
                                if(!$modelClienteUpdate->save()){
                                    return $modelClienteUpdate->getErrors();
                                    //die();
                                }
                            }
                            
                        }
                    }
                } 

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'todo funciono',
                    'data' => [],
                    'status' => 200
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas Clientes y ClientesCiudadanosDetalles 
     **/
    public static function procesamientoDatosClientesOempresas()
    {

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);

        # Tablas Clientes y ClientesCiudadanosDetalles
        # Consultamos las diferentes tablas de bodega_empresas, sgd_oem_oempresas, sgd_ciu_ciudadano
        if(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo'] == 'Orfeo38'){
            $sgd_oem_oempresas = "SELECT sgd_oem_codigo as codigo, oe.sgd_oem_oempresa as nombreCliente, oe.sgd_oem_rep_legal as primerApellidoCliente, '' as segundoApellidoCliente, oe.sgd_oem_nit as numeroDocumentoCliente, oe.sgd_oem_direccion as direccionCliente, oe.sgd_oem_telefono as telefonoCliente, oe.dpto_codi as idNivelGeografico2, oe.muni_codi as idNivelGeografico3, oe.id_pais as idNivelGeografico1, '10' as estadoCliente, '1' as idTipoPersona, 'oempresas' as tabla, tdid_codi FROM sgd_oem_oempresas oe order by sgd_oem_codigo asc";
        }else{
            $sgd_oem_oempresas = "SELECT sgd_oem_codigo as codigo, oe.sgd_oem_oempresa as nombreCliente, oe.sgd_oem_rep_legal as primerApellidoCliente, '' as segundoApellidoCliente, oe.sgd_oem_nit as numeroDocumentoCliente, oe.email as correoElectronicoCliente, oe.sgd_oem_direccion as direccionCliente, oe.sgd_oem_telefono as telefonoCliente, oe.dpto_codi as idNivelGeografico2, oe.muni_codi as idNivelGeografico3, oe.id_pais as idNivelGeografico1, '10' as estadoCliente, '1' as idTipoPersona, 'oempresas' as tabla, tdid_codi FROM sgd_oem_oempresas oe order by sgd_oem_codigo asc";
        }
        $unionSql = $conexionOrfeo38->createCommand("$sgd_oem_oempresas");

        try {      

            # Evalua e inserta en la tabla clientes
            $resultConsultaOrfeo38Index = $unionSql->queryAll();
            if($resultConsultaOrfeo38Index){

                foreach($resultConsultaOrfeo38Index as $val) {
                    
                    $modelCliente = Clientes::find()
                                    ->where(['numeroDocumentoCliente' => trim($val['numerodocumentocliente'])])
                                    ->orWhere(['homologacionCodiOemClientes' => $val['codigo']]);
                    $modelCliente = $modelCliente->one();

                    if(!$modelCliente or is_null($modelCliente)){


                        if(strlen($val['nombrecliente']) > 2 && trim($val['nombrecliente']) != ''){
                            // dd($val, strlen($val['nombrecliente']), trim($val['nombrecliente']));

                            if(strlen($val['numerodocumentocliente']) < 15){
                    
                                # SI el numero de identidad tiene un - quiere decir que es una persona juridica y no se debe dividir
                                # se hace este tratamiento para guardar la información de la estructura de OrfeoNG, esto solo aplica para persona natural
                                $strposDoc = strpos($val['numerodocumentocliente'], '-');  
                                if ($strposDoc === false) {
                                    
                                    // Si llega información del nombre del cliente se procesa y se aplica el explode
                                    if($val['nombrecliente'] != ''){
                                        
                                        // Si hay registros clasificados como empresa se proceso de forma independiente
                                        // sin hacerle explode a los registros para separar la información
                                        if($val['tdid_codi'] == 4){
                                            $nombreCliente = trim($val['nombrecliente']);
                                            $segundoNombreCliente = '';
                                        }
                                        else{
                                            $explodeCliente = explode(' ', $val['nombrecliente']);
                                            if(count($explodeCliente) == 1){
                                                $nombreCliente = $explodeCliente[0];
                                                $segundoNombreCliente = '--';
                                            }
                                            // como la información del orfeo anterior no manejaba una diferencia de persona natural
                                            // a persona juridica toca manipular el nombre del cliente y separarlo por el espacio
                                            elseif(count($explodeCliente) >= 2 and count($explodeCliente) < 4){

                                                $nombreCliente = $explodeCliente[0];
                                                $segundoNombreCliente = $explodeCliente[1];
                                                
                                                // Si lo que se esta leyendo es una empresa se deja el apellido vacio sino llega esta info
                                                if(isset($explodeCliente[3]) && isset($explodeCliente[2])){
                                                    $val['primerapellidocliente'] = $explodeCliente[2].' '.$explodeCliente[3];
                                                }
                                                elseif(isset($explodeCliente[2])){
                                                    $val['primerapellidocliente'] = $explodeCliente[2];
                                                }
                                                else{
                                                    $val['primerapellidocliente'] = '';
                                                }                                        
                                                
                                            }
                                        }
                                            
                                    }else{
                                        $nombreCliente = '--';
                                        $segundoNombreCliente = '--';
                                    }
                                    
                                    // Se evalua el apellido para saber si tiene información y si es asi, se hace un explode para separar los datos
                                    if($val['primerapellidocliente'] != ''){

                                        if($val['tdid_codi'] == 4){
                                            $primerApellidoCliente = trim($val['primerapellidocliente']);
                                            $segundoApellidoCliente = '';
                                        }
                                        else{
                                            $primerapellidoclienteExplode = explode(' ', $val['primerapellidocliente']);
                                            if(count($primerapellidoclienteExplode) == 1){
                                                $primerApellidoCliente = $primerapellidoclienteExplode[0];
                                                $segundoApellidoCliente = '--';
                                            }
                                            elseif(count($primerapellidoclienteExplode) == 2){
                                                $primerApellidoCliente = $primerapellidoclienteExplode[0];
                                                $segundoApellidoCliente = $primerapellidoclienteExplode[1];
                                            }
                                            elseif(count($primerapellidoclienteExplode) >= 3){
        
                                                if($primerapellidoclienteExplode[2] != ''){
                                                    $primerApellidoCliente = $primerapellidoclienteExplode[0];
                                                    $segundoApellidoCliente = $primerapellidoclienteExplode[2];
                                                }else{
                                                    $primerApellidoCliente = $primerapellidoclienteExplode[0];
                                                    $segundoApellidoCliente = $primerapellidoclienteExplode[1];
                                                }                                  
                                            }
                                        }
                                        
                                    }else{
                                        $primerApellidoCliente = '--';
                                        $segundoApellidoCliente = '';
                                    }     
                                    
                                    $val['nombrecliente'] = $nombreCliente;
                                    $val['primerapellidocliente'] = $primerApellidoCliente;
                                    $val['segundoapellidocliente'] = $segundoApellidoCliente;
                                    $val['segundonombrecliente'] = $segundoNombreCliente;
                                    $val['idtipopersona'] = Yii::$app->params['tipoPersonaText']['personaJuridica'];
                                }
                                else{ 
                                    $val['segundonombrecliente'] = null; 
                                }

                                // si es anonimo no se hace ningun proceso porque ya existe en OrfeoNg
                                if($val['nombrecliente'] != 'ANONIMO'){

                                    $configGeneral = ConfiguracionGeneralController::generalConfiguration();
                                    $numeroDocConsecutivo = $configGeneral['data']['iniConsClienteCgGeneral'] + 1;
                                    $numeroDocConsecutivo = str_pad($numeroDocConsecutivo,11,'0', STR_PAD_LEFT);

                                    if(strlen($val['telefonocliente']) > 30){
                                        $val['telefonocliente'] = 'sin información';
                                    }

                                    if(isset($val['correoelectronicocliente'])){
                                        $val['correoelectronicocliente'] = trim($val['correoelectronicocliente']);
                                    }
                                    else{  $val['correoelectronicocliente'] = 'sin correo'; }

                                    $modelClienteNew = new Clientes();
                                    $modelClienteNew->nombreCliente = $val['nombrecliente'] != '' ? trim($val['nombrecliente']) : 'sin información';                        
                                    $modelClienteNew->segundoNombreCliente = $val['segundonombrecliente'] != '' ? trim($val['segundonombrecliente']) : 'sin información';
                                    $modelClienteNew->primerApellidoCliente = $val['primerapellidocliente'] != '' ? trim($val['primerapellidocliente']) : 'sin información';                     
                                    $modelClienteNew->segundoApellidoCliente = $val['segundoapellidocliente'] != '' ? trim($val['segundoapellidocliente']) : 'sin información';
                                    $modelClienteNew->numeroDocumentoCliente = $val['numerodocumentocliente'] != '' ? trim($val['numerodocumentocliente']) : (string) $numeroDocConsecutivo;
                                    $modelClienteNew->correoElectronicoCliente = $val['correoelectronicocliente'] != '' ? $val['correoelectronicocliente'] : 'sin correo';                        
                                    $modelClienteNew->direccionCliente = $val['direccioncliente'] != '' ? trim($val['direccioncliente']) : 'sin dirección';
                                    $modelClienteNew->telefonoCliente = $val['telefonocliente'] != '' ? trim($val['telefonocliente']) : 'sin información';
                                    $modelClienteNew->idTipoPersona = $val['idtipopersona']; 
                                    
                                    # Para los municipios, departamentos y paises se hace una homologación agregando en orfeoNG el id del orfeo tradicional
                                    # para que con este proceso se obtenga información de equivalencia
                                    $modelNivelGeografico1 = NivelGeografico1::findOne(['homologacionNivelGeografico1' => $val['idnivelgeografico1']]);
                                    $modelNivelGeografico2 = NivelGeografico2::findOne(['homologacionNivelGeografico2' => $val['idnivelgeografico2']]);
                                    $modelNivelGeografico3 = NivelGeografico3::find()->where('homologacionNivelGeografico1='.$val['idnivelgeografico1'].' and homologacionNivelGeografico2='.$val['idnivelgeografico2'].' and homologacionNivelGeografico3='.$val['idnivelgeografico3'])->one();

                                    $modelClienteNew->idNivelGeografico2 = isset($modelNivelGeografico2->nivelGeografico2) ? $modelNivelGeografico2->nivelGeografico2 : Yii::$app->params['nivelGeografico']['nivelGeograficoDepartamento'];
                                    $modelClienteNew->idNivelGeografico3 = isset($modelNivelGeografico3->nivelGeografico3) ? $modelNivelGeografico3->nivelGeografico3 : Yii::$app->params['nivelGeografico']['nivelGeograficoMunicipio'];
                                    $modelClienteNew->idNivelGeografico1 = isset($modelNivelGeografico1->nivelGeografico1) ? $modelNivelGeografico1->nivelGeografico1 : Yii::$app->params['nivelGeografico']['nivelGeograficoPais'];
                                    
                                    // Validamos cual tabla es la que se esta procesando para asi poder guardar el codigo
                                    $modelClienteNew->homologacionCodiOemClientes = $val['codigo'];
                                    
                                    // dd($modelClienteNew);

                                    if(!$modelClienteNew->save()){
                                        return $modelClienteNew->getErrors();
                                        //die();
                                    }
                                }
                                else{
                                    $modelClienteUpdate = Clientes::findOne(['numeroDocumentoCliente' => '1111111111111']);
                                    $modelClienteUpdate->homologacionCodiOemClientes = $val['codigo'];
                                    if(!$modelClienteUpdate->save()){
                                        return $modelClienteUpdate->getErrors();
                                        //die();
                                    }
                                }
                                
                            }
                        
                        }
                    }
                } 

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'todo funciono',
                    'data' => [],
                    'status' => 200
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas Clientes y ClientesCiudadanosDetalles 
     **/
    public static function procesamientoDatosClientesCiudadanos()
    {

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);

        # Tablas Clientes y ClientesCiudadanosDetalles
        # Consultamos las diferentes tablas de bodega_empresas, sgd_oem_oempresas, sgd_ciu_ciudadano
        $sgd_ciu_ciudadano = "SELECT sgd_ciu_codigo as codigo, ciu.sgd_ciu_nombre as nombreCliente, ciu.sgd_ciu_apell1 as primerApellidoCliente, ciu.sgd_ciu_apell2 as segundoApellidoCliente, ciu.sgd_ciu_cedula as numeroDocumentoCliente, ciu.sgd_ciu_email as correoElectronicoCliente, ciu.sgd_ciu_direccion as direccionCliente, ciu.sgd_ciu_telefono as telefonoCliente, ciu.dpto_codi as idNivelGeografico2, ciu.muni_codi as idNivelGeografico3, ciu.id_pais as idNivelGeografico1, '10' as estadoCliente, '2' as idTipoPersona, 'ciudadano' as tabla FROM sgd_ciu_ciudadano ciu order by sgd_ciu_codigo asc";
        $unionSql = $conexionOrfeo38->createCommand("$sgd_ciu_ciudadano");

        try {      

            # Evalua e inserta en la tabla clientes
            $resultConsultaOrfeo38Index = $unionSql->queryAll();
            if($resultConsultaOrfeo38Index){

                foreach($resultConsultaOrfeo38Index as $val) {
                    
                    $modelCliente = Clientes::find()
                                    ->where(['numeroDocumentoCliente' => trim($val['numerodocumentocliente'])])
                                    ->orWhere(['homologacionCodiCiuClientes' => $val['codigo']]);
                    $modelCliente = $modelCliente->one();

                    if(!$modelCliente or is_null($modelCliente)){

                        if(strlen($val['numerodocumentocliente']) < 15){

                            # SI el numero de identidad tiene un - quiere decir que es una persona juridica y no se debe dividir
                            # se hace este tratamiento para guardar la información de la estructura de OrfeoNG, esto solo aplica para persona natural
                            $strposDoc = strpos($val['numerodocumentocliente'], '-');  
                            if ($strposDoc === false) {

                                // Si llega información del nombre del cliente se procesa y se aplica el explode
                                if($val['nombrecliente'] != ''){
                                    
                                    $explodeCliente = explode(' ', $val['nombrecliente']);
                                    if(count($explodeCliente) == 1){
                                        $nombreCliente = $explodeCliente[0];
                                        $segundoNombreCliente = '--';
                                    }
                                    // como la información del orfeo anterior no manejaba una diferencia de persona natural
                                    // a persona juridica toca manipular el nombre del cliente y separarlo por el espacio
                                    elseif(count($explodeCliente) >= 2 and count($explodeCliente) < 4){

                                        $nombreCliente = $explodeCliente[0];
                                        $segundoNombreCliente = $explodeCliente[1];
                                        
                                        // Si lo que se esta leyendo es una empresa se deja el apellido vacio sino llega esta info
                                        if(isset($explodeCliente[3]) && isset($explodeCliente[2])){
                                            $val['primerapellidocliente'] = $explodeCliente[2].' '.$explodeCliente[3];
                                        }
                                        elseif(isset($explodeCliente[2])){
                                            $val['primerapellidocliente'] = $explodeCliente[2];
                                        }
                                        else{
                                            $val['primerapellidocliente'] = '';
                                        }

                                    }
                                    elseif(count($explodeCliente) >= 4){
                                        $nombreCliente = trim($val['nombrecliente']);
                                        $segundoNombreCliente = '';
                                    }
                                }else{
                                    $nombreCliente = '--';
                                    $segundoNombreCliente = '--';
                                }

                                // Se evalua el apellido para saber si tiene información y si es asi, se hace un explode para separar los datos
                                if($val['primerapellidocliente'] != ''){

                                    $primerapellidoclienteExplode = explode(' ', $val['primerapellidocliente']);

                                    if(count($primerapellidoclienteExplode) == 1){
                                        $primerApellidoCliente = $primerapellidoclienteExplode[0];
                                        $segundoApellidoCliente = '--';
                                    }
                                    elseif(count($primerapellidoclienteExplode) == 2){
                                        $primerApellidoCliente = $primerapellidoclienteExplode[0];
                                        $segundoApellidoCliente = $primerapellidoclienteExplode[1];
                                    }
                                    elseif(count($primerapellidoclienteExplode) >= 3){

                                        if($primerapellidoclienteExplode[2] != ''){
                                            $primerApellidoCliente = $primerapellidoclienteExplode[0];
                                            $segundoApellidoCliente = $primerapellidoclienteExplode[2];
                                        }else{
                                            $primerApellidoCliente = $primerapellidoclienteExplode[0];
                                            $segundoApellidoCliente = $primerapellidoclienteExplode[1];
                                        }                                  
                                    }else{
                                        $primerApellidoCliente = $val['primerapellidocliente'];
                                    }
                                    
                                }else{
                                    $primerApellidoCliente = '--';
                                    $segundoApellidoCliente = '--';
                                }           
                                
                                // Se evalua el apellido para saber si tiene información y si es asi, se hace un explode para separar los datos
                                if($val['segundoapellidocliente'] != ''){

                                    $segundoapellidoclienteExplode = explode(' ', $val['segundoapellidocliente']);

                                    if(count($segundoapellidoclienteExplode) == 1){
                                        $segundoApellidoCliente = $segundoapellidoclienteExplode[0];
                                    }
                                    elseif(count($segundoapellidoclienteExplode) == 2){
                                        $segundoApellidoCliente = $segundoapellidoclienteExplode[1];
                                    }
                                    elseif(count($segundoapellidoclienteExplode) >= 3){

                                        if($primerapellidoclienteExplode[2] != ''){
                                            $segundoApellidoCliente = $segundoapellidoclienteExplode[2];
                                        }else{
                                            $segundoApellidoCliente = $segundoapellidoclienteExplode[1];
                                        }                                  
                                    }else{
                                        $segundoApellidoCliente = $val['segundoapellidocliente'];
                                    }
                                    
                                }else{
                                    $segundoApellidoCliente = '--';
                                }          

                                $val['nombrecliente'] = $nombreCliente;
                                $val['primerapellidocliente'] = $primerApellidoCliente;
                                $val['segundoapellidocliente'] = $segundoApellidoCliente;
                                $val['segundonombrecliente'] = $segundoNombreCliente;
                                $val['idtipopersona'] = Yii::$app->params['tipoPersonaText']['personaNatural'];
                            }
                            else{ 
                                $val['segundonombrecliente'] = null; 
                            }

                            // si es anonimo no se hace ningun proceso porque ya existe en OrfeoNg
                            if($val['nombrecliente'] != 'ANONIMO'){  
                                
                                //Inicio de la transacción
                                $transaction = Yii::$app->db->beginTransaction();

                                if($val['numerodocumentocliente'] == '' or strlen($val['numerodocumentocliente']) == 0 or strlen($val['numerodocumentocliente']) == 1){                                    
                                    $configGeneral = ConfiguracionGeneralController::generalConfiguration();
                                    $numeroDocConsecutivo = $configGeneral['data']['iniConsClienteCgGeneral'] + 1;
                                    $numeroDocConsecutivo = str_pad($numeroDocConsecutivo,11,'0', STR_PAD_LEFT);
                                    $consecutivo = $numeroDocConsecutivo;
                                }
                                else{
                                    $numeroDocConsecutivo = trim($val['numerodocumentocliente']);
                                    $consecutivo = '';
                                }

                                if($val['correoelectronicocliente'] != '' or $val['correoelectronicocliente'] != null or isset($val['correoelectronicocliente'])){
                                    
                                    if(filter_var($val['correoelectronicocliente'], FILTER_VALIDATE_EMAIL)){
                                        $val['correoelectronicocliente'] = $val['correoelectronicocliente'];
                                    }else{
                                        $val['correoelectronicocliente'] = 'sin información';
                                    }
                                    
                                }
                                else{ $val['correoelectronicocliente'] = 'sin información'; }

                                $modelClienteNew = new Clientes();
                                $modelClienteNew->nombreCliente = $val['nombrecliente'] != '' ? trim($val['nombrecliente']) : 'sin información';                        
                                $modelClienteNew->segundoNombreCliente = $val['segundonombrecliente'] != '' ? trim($val['segundonombrecliente']) : '';
                                $modelClienteNew->primerApellidoCliente = $val['primerapellidocliente'] != '' ? trim($val['primerapellidocliente']) : 'sin información';                     
                                $modelClienteNew->segundoApellidoCliente = $val['segundoapellidocliente'] != '' ? trim($val['segundoapellidocliente']) : '';
                                $modelClienteNew->numeroDocumentoCliente = $numeroDocConsecutivo != '' ? (string) $numeroDocConsecutivo : 'sin documento';
                                $modelClienteNew->correoElectronicoCliente = $val['correoelectronicocliente'] != '' ? trim($val['correoelectronicocliente']) : 'sin correo';                        
                                $modelClienteNew->direccionCliente = $val['direccioncliente'] != '' ? trim($val['direccioncliente']) : 'sin dirección';
                                $modelClienteNew->telefonoCliente = $val['telefonocliente'] != '' ? trim($val['telefonocliente']) : 'sin información';
                                $modelClienteNew->idTipoPersona = $val['idtipopersona']; 
                                
                                # Para los municipios, departamentos y paises se hace una homologación agregando en orfeoNG el id del orfeo tradicional
                                # para que con este proceso se obtenga información de equivalencia
                                $modelNivelGeografico1 = NivelGeografico1::findOne(['homologacionNivelGeografico1' => $val['idnivelgeografico1']]);
                                $modelNivelGeografico2 = NivelGeografico2::findOne(['homologacionNivelGeografico2' => $val['idnivelgeografico2']]);
                                $modelNivelGeografico3 = NivelGeografico3::find()->where('homologacionNivelGeografico1='.$val['idnivelgeografico1'].' and homologacionNivelGeografico2='.$val['idnivelgeografico2'].' and homologacionNivelGeografico3='.$val['idnivelgeografico3'])->one();

                                $modelClienteNew->idNivelGeografico2 = isset($modelNivelGeografico2->nivelGeografico2) ? $modelNivelGeografico2->nivelGeografico2 : Yii::$app->params['nivelGeografico']['nivelGeograficoDepartamento'];
                                $modelClienteNew->idNivelGeografico3 = isset($modelNivelGeografico3->nivelGeografico3) ? $modelNivelGeografico3->nivelGeografico3 : Yii::$app->params['nivelGeografico']['nivelGeograficoMunicipio'];
                                $modelClienteNew->idNivelGeografico1 = isset($modelNivelGeografico1->nivelGeografico1) ? $modelNivelGeografico1->nivelGeografico1 : Yii::$app->params['nivelGeografico']['nivelGeograficoPais'];
                                
                                // Validamos cual tabla es la que se esta procesando para asi poder guardar el codigo
                                $modelClienteNew->homologacionCodiCiuClientes = $val['codigo'];

                                if(!$modelClienteNew->save()){
                                    $transaction->rollBack();
                                    return $modelClienteNew->getErrors();
                                    //die();
                                }
                                // return $modelClienteNew;
                                // die();

                                # Consulta de la configuración general del sistema activa
                                $modelCgGeneral = CgGeneral::findOne(['estadoCgGeneral' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
                                if($consecutivo != ''){
                                    $modelCgGeneral->iniConsClienteCgGeneral = $consecutivo;
                                    if(!$modelCgGeneral->save()){
                                        $transaction->rollBack();
                                        return $modelCgGeneral->getErrors();
                                        //die();
                                    }
                                }                               

                                #Una vez creado el cliente se procede a crear el usuario externo para que se pueda utilizar el formulario de pqrs publico 
                                $model_user = new User;
                                $model_user->username = (string) $modelClienteNew->numeroDocumentoCliente;
                                $roles = Roles::find()->where([Yii::$app->params['like'], 'nombreRol', Yii::$app->params['RolUserPqrs']])->one();

                                $model_user->idRol = $roles['idRol'];
                                $model_user->idGdTrdDependencia = $configGeneral['data']['idDependenciaPqrsCgGeneral'];
                                $model_user->idUserTipo = Yii::$app->params['tipoUsuario']['Externo'];   
                                $model_user->setPassword($modelClienteNew->numeroDocumentoCliente);
                                $model_user->generateAuthKey();                                
                                $model_user->accessToken = $model_user->generateAccessToken();
                                $model_user->intentos = 1;
                                $model_user->fechaVenceToken = date("Y-m-d", strtotime(date("Y-m-d") . "+ " . Yii::$app->params['TimeExpireToken'] . " days"));
                                $model_user->ldap = false;
                                $model_user->status = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                                $model_user->email = $modelClienteNew->correoElectronicoCliente;
                                $model_user->licenciaAceptada = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                               
                                // return $model_user;
                                // die();

                                // if (!$model_user->save()) {
                                //     $transaction->rollBack();
                                //     echo '<pre>';
                                //     print_r($val);
                                //     echo '</pre>';
                                //     echo ' <br> -------------------- ';
                                //     echo '<pre>';
                                //     print_r($modelClienteNew);
                                //     echo '</pre>';
                                //     echo ' <br>  ';
                                //     return $model_user->getErrors();
                                //     die();
                                // }

                                # Datos para la tabla clientesCiudadanosDetalles
                                $model_clientes_detalles = new ClientesCiudadanosDetalles;
                                $model_clientes_detalles->idCliente = $modelClienteNew->idCliente;
                                $model_clientes_detalles->idUser = $model_user->id;
                                $model_clientes_detalles->idTipoIdentificacion = 1;
                                
                                # Datos de PQRS caracterización de usuarios
                                $model_clientes_detalles->generoClienteCiudadanoDetalle = Yii::$app->params['generoClienteCiudadanoDetalle'][0]['text']['N/A'];
                                $model_clientes_detalles->rangoEdadClienteCiudadanoDetalle = Yii::$app->params['rangoEdadClienteCiudadanoDetalle'][0]['text']['No'];
                                $model_clientes_detalles->vulnerabilidadClienteCiudadanoDetalle	= Yii::$app->params['vulnerabilidadClienteCiudadanoDetalle']['text']['Ninguno'];
                                $model_clientes_detalles->etniaClienteCiudadanoDetalle	 = Yii::$app->params['etniaClienteCiudadanoDetalle'][0]['text']['No'];
                                $model_clientes_detalles->actEcomicaClienteCiudadanoDetalle = Yii::$app->params['actEcomicaClienteCiudadanoDetalle']['text']['No'];
                                $model_clientes_detalles->condDiscapacidadClienteCiudadanoDetalle = Yii::$app->params['condDiscapacidadClienteCiudadanoDetalle']['text']['No'];
                                $model_clientes_detalles->estratoClienteCiudadanoDetalle = Yii::$app->params['estratoClienteCiudadanoDetalle']['text']['0'];
                                $model_clientes_detalles->grupoInteresClienteCiudadanoDetalle = Yii::$app->params['grupoInteresClienteCiudadanoDetalle']['text']['No'];
                                $model_clientes_detalles->grupoSisbenClienteCiudadanoDetalle = Yii::$app->params['grupoSisbenClienteCiudadanoDetalle']['text']['No tiene'];
                                $model_clientes_detalles->escolaridadClienteCiudadanoDetalle = Yii::$app->params['escolaridadClienteCiudadanoDetalle']['text']['No'];

                                // if (!$model_clientes_detalles->save()) {
                                //     $transaction->rollBack();
                                //     echo '<pre>';
                                //     print_r($val);
                                //     echo '</pre>';
                                //     echo ' <br> -------------------- ';
                                //     echo '<pre>';
                                //     print_r($modelClienteNew);
                                //     echo '</pre>';
                                //     echo ' <br>  ';
                                //     return $model_clientes_detalles->getErrors();
                                //     die();
                                // }

                                $transaction->commit();

                            }
                            else{
                                $modelClienteUpdate = Clientes::findOne(['numeroDocumentoCliente' => '1111111111111']);
                                $modelClienteUpdate->homologacionCodiCiuClientes = $val['codigo'];
                                if(!$modelClienteUpdate->save()){
                                    return $modelClienteUpdate->getErrors();
                                    die();
                                }
                            }
                            
                        }
                    }
                } 

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'todo funciono',
                    'data' => [],
                    'status' => 200
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas datosocr 
     **/
    public static function procesamientoDatosOCR()
    {
        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);
        $versionSO =  SELF::configuracionmigracion();

        # Tablas datosocr
        # Consultamos las diferentes tablas de datosocr
        $datosocr = $conexionOrfeo38->createCommand("SELECT * FROM datosocr");

        try {

            # Evalua e inserta en la tabla datosocr 
            $resultdatosocr = $datosocr->queryAll();
            if($resultdatosocr){
                foreach($resultdatosocr as $valDatosocr) {
                    $modelPaises = OcrDatos::findOne(['nomNivelGeografico1' => $valDatosocr['nombre_pais']]);
                    if($modelPaises && $modelPaises->homologacionNivelGeografico1 == null){
                        $modelPaises->homologacionNivelGeografico1 = $valPais['id_pais'];
                        $modelPaises->save();
                    }                 
                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
                ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas roles
     * 
     **/
    public static function procesamientoDatosRoles()
    {
        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);
        $versionSO =  SELF::configuracionmigracion();

        # Tablas roles
        # Consultamos las diferentes tablas de roles
        $roles = $conexionOrfeo38->createCommand("SELECT * FROM roles");

        try {

            # Evalua e inserta en la tabla roles 
            $resultroles = $roles->queryAll();
            if($resultroles){
                foreach($resultroles as $valRoles) {                    

                    # se busca primero si el roles existe, si es asi se actualiza la homologación, sino existe se procede a crear el registro
                    if($valRoles['nomb_rol'] == 'FUNCIONARIO'){
                        $valRoles['nomb_rol'] = Yii::$app->params['tipoUsuarioText'][4];
                    }
                    elseif($valRoles['nomb_rol'] == 'ADMINISTRADOR TABLAS DE RETENCIÓN DOCUMENTAL'){
                        $valRoles['nomb_rol'] = Yii::$app->params['tipoUsuarioText'][2];
                    }
                    elseif($valRoles['nomb_rol'] == 'VENTANILLA DE RADICACIÓN'){
                        $valRoles['nomb_rol'] = Yii::$app->params['tipoUsuarioText'][3];
                    }
                    elseif($valRoles['nomb_rol'] == 'ADMINISTRADOR DEL SISTEMA'){
                        $valRoles['nomb_rol'] = Yii::$app->params['tipoUsuarioText'][1];
                    }
                    elseif($valRoles['nomb_rol'] == 'JEFE'){
                        $valRoles['nomb_rol'] = Yii::$app->params['tipoUsuarioText'][5];
                    }

                    $modelRoles = Roles::find()->where("nombreRol like '%".ucwords(strtolower($valRoles['nomb_rol']))."%'")->one(); 
                    if($modelRoles){
                        $modelRoles->homologacionRoles = $valRoles['cod_rol'];
                        $modelRoles->save();
                    }
                    else{
                        $modelRolesNew = new Roles();
                        $modelRolesNew->homologacionRoles = $valRoles['cod_rol'];
                        $modelRolesNew->nombreRol = ucwords(strtolower($valRoles['nomb_rol']));
                        $modelRolesNew->idRolNivelBusqueda = Yii::$app->params['searchLevelText']['Basico'];
                        $modelRolesNew->save(); 
                    }
                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
                ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas parametrización dependencias, 
     **/
    public static function procesamientoDatosDependencias()
    {

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);

        # Tablas dependencias
        # Consultamos las diferentes tablas de dependencia, series, subseries, tipos documentales, matriz de relación
        $dependencia = $conexionOrfeo38->createCommand("SELECT depe_codi, depe_nomb, depe_codi_padre FROM dependencia");
        $series = $conexionOrfeo38->createCommand("SELECT * FROM sgd_srd_seriesrd");
        $subseries = $conexionOrfeo38->createCommand("SELECT * FROM sgd_sbrd_subserierd");
        $tiposdocumentales = $conexionOrfeo38->createCommand("SELECT * FROM sgd_tpr_tpdcumento");
        $matrizrelacion = $conexionOrfeo38->createCommand("SELECT * FROM sgd_mrd_matrird");

        try {

            //Inicio de la transacción
            // $transaction = Yii::$app->db->beginTransaction();

            # Evalua e inserta en la tabla dependencias 
            $resultdependencia = $dependencia->queryAll();
            if($resultdependencia){
                foreach($resultdependencia as $valDependencia) {

                    $modelDependencia = GdTrdDependencias::findOne(['codigoGdTrdDependencia' => $valDependencia['depe_codi']]);
                    $modelDependenciaPadre = GdTrdDependencias::findOne(['codigoGdTrdDependencia' => $valDependencia['depe_codi_padre']]);
                    $modelRegional = CgRegionales::find()->where(['nombreCgRegional' => Yii::$app->params['regionalDefaul']]);  
                    $modelRegional = $modelRegional->one(); 

                    if(!$modelDependencia){
                        
                        $modelDependenciaNew = new GdTrdDependencias();
                        $modelDependenciaNew->nombreGdTrdDependencia = strtoupper($valDependencia['depe_nomb']);
                        $modelDependenciaNew->codigoGdTrdDepePadre = isset($modelDependenciaPadre->idGdTrdDependencia) ? $modelDependenciaPadre->idGdTrdDependencia : 0;
                        $modelDependenciaNew->codigoGdTrdDependencia = trim($valDependencia['depe_codi']);      
                        $modelDependenciaNew->idCgRegional = $modelRegional->idCgRegional;
 
                        if (!$modelDependenciaNew->save()) {
                            // $transaction->rollBack();
                            dd($modelDependenciaNew->getErrors());
                            // echo '<pre>';
                            // print_r($modelDependenciaNew->getErrors());
                            // echo '</pre>';
                            // echo '<br> ----- <br> ';
                        }
                        
                    } 
                    else{
                        $modelDependencia->codigoGdTrdDepePadre = isset($modelDependenciaPadre->idGdTrdDependencia) ? $modelDependenciaPadre->idGdTrdDependencia : 0;
                        $modelDependencia->save();
                    }                
                }
            }

            # Evalua e inserta en la tabla series 
            $resultseries = $series->queryAll();
            if($resultseries){
                foreach($resultseries as $valSeries) {

                    $codigoGdTrdSerie = GdTrdSeries::findOne(['codigoGdTrdSerie' => str_pad($valSeries['sgd_srd_codigo'], 2, '0', STR_PAD_LEFT)]);

                    if(!$codigoGdTrdSerie){
                    
                        $modelSeriesNew = new GdTrdSeries();
                        $modelSeriesNew->nombreGdTrdSerie = trim($valSeries['sgd_srd_descrip']);
                        $modelSeriesNew->codigoGdTrdSerie = str_pad($valSeries['sgd_srd_codigo'], 2, '0', STR_PAD_LEFT);

                        if($valSeries['sgd_srd_estado'] == 1){
                            $sgd_srd_estado = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                        
                        }else{ $sgd_srd_estado = CgEstados::getCodigoEstado('statusTodoText', 'inactivo'); }

                        $modelSeriesNew->estadoGdTrdSerie = $sgd_srd_estado;

                        if (!$modelSeriesNew->save()) {
                            // $transaction->rollBack();

                            dd($modelSeriesNew->getErrors());

                            // echo '<pre>';
                            // print_r($modelSeriesNew->getErrors());
                            // echo '</pre>';
                            // echo '<br> ----- <br> ';

                        }

                    }               
                }
            }

            # Evalua e inserta en la tabla subseries 
            $resultsubseries = $subseries->queryAll();
            if($resultsubseries){
                foreach($resultsubseries as $valSubseries) {

                    $modelGdTrdSeries = GdTrdSeries::find()->where(['codigoGdTrdSerie' => str_pad($valSubseries['sgd_srd_codigo'], 2, '0', STR_PAD_LEFT)]);
                    $modelGdTrdSeries = $modelGdTrdSeries->one();

                    if($modelGdTrdSeries){

                        $modelGdTrdSubseries = GdTrdSubseries::findOne(['idGdTrdSerie' => $modelGdTrdSeries->idGdTrdSerie]);

                        if(!$modelGdTrdSubseries){
                        
                            $modelSubseriesNew = new GdTrdSubseries();
                            $modelSubseriesNew->nombreGdTrdSubserie = trim($valSubseries['sgd_sbrd_descrip']);
                            $modelSubseriesNew->codigoGdTrdSubserie = str_pad($valSubseries['sgd_sbrd_codigo'], 2, '0', STR_PAD_LEFT);
                            $modelSubseriesNew->tiempoGestionGdTrdSubserie = $valSubseries['sgd_sbrd_tiemag'];
                            $modelSubseriesNew->tiempoCentralGdTrdSubserie = $valSubseries['sgd_sbrd_tiemac'];

                            // Soporte papel
                            if(trim($valSubseries['sgd_sbrd_soporte']) == 'PAPEL' or $valSubseries['sgd_sbrd_soporte']== 1){
                                $modelSubseriesNew->pSoporteGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                            }else{
                                $modelSubseriesNew->pSoporteGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                            }

                            // Soporte electónico
                            if(trim($valSubseries['sgd_sbrd_soporte']) == 'MEDIO MAGNETICO' or trim($valSubseries['sgd_sbrd_soporte']) == 'MEDIO DIGITAL'){
                                $modelSubseriesNew->eSoporteGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                            }else{
                                $modelSubseriesNew->eSoporteGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                            }

                            // Soporte papel y electónico
                            if(trim($valSubseries['sgd_sbrd_soporte']) == 'PAPEL' or trim($valSubseries['sgd_sbrd_soporte']) == 'PAPEL Y MEDIO DIGITAL'){
                                $modelSubseriesNew->eSoporteGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                                $modelSubseriesNew->pSoporteGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                            }else{
                                $modelSubseriesNew->eSoporteGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                                $modelSubseriesNew->pSoporteGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                            }
                            
                            $modelSubseriesNew->oSoporteGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                            $disposicionFinal = $valSubseries['sgd_sbrd_dispfin'];
                            
                            // Disposición final CONSERVACION TOTAL
                            if(trim($disposicionFinal) == 'CONSERVACION TOTAL' or trim($disposicionFinal) == 'Conservacion Total' or trim($disposicionFinal) == '1'){
                                $modelSubseriesNew->ctDisposicionFinalGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                            }else{
                                $modelSubseriesNew->ctDisposicionFinalGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                            }

                            // Disposición final ELIMINACION
                            if(trim($disposicionFinal) == 'ELIMINACION'){
                                $modelSubseriesNew->eDisposicionFinalGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                            }else{
                                $modelSubseriesNew->eDisposicionFinalGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                            }

                            // Disposición final SELECCION
                            if(trim($disposicionFinal) == 'SELECCION' or trim($disposicionFinal) == 'Selección'){
                                $modelSubseriesNew->sDisposicionFinalGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                            }else{
                                $modelSubseriesNew->sDisposicionFinalGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                            }

                            // Disposición final MEDIO TECNOLOGICO
                            if(trim($disposicionFinal) == 'MEDIO TECNOLOGICO'){
                                $modelSubseriesNew->mDisposicionFinalGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                            }else{
                                $modelSubseriesNew->mDisposicionFinalGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                            }

                            // Disposición final C.TOTAL / M.TECNOLOGICO
                            if(trim($disposicionFinal) == 'C.TOTAL / M.TECNOLOGICO'){
                                $modelSubseriesNew->mDisposicionFinalGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                                $modelSubseriesNew->ctDisposicionFinalGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                            }else{
                                $modelSubseriesNew->mDisposicionFinalGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                                $modelSubseriesNew->ctDisposicionFinalGdTrdSubserie = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                            }

                            $modelSubseriesNew->procedimientoGdTrdSubserie = strlen($valSubseries['sgd_sbrd_procedi']) > 0 ? trim($valSubseries['sgd_sbrd_procedi']) : 'sin procedimiento';
                            $modelSubseriesNew->idGdTrdSerie = $modelGdTrdSeries->idGdTrdSerie;

                            if($valSubseries['sgd_sbrd_estado'] == 1){
                                $sgd_sbrd_estado = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                            
                            }else{ $sgd_sbrd_estado = CgEstados::getCodigoEstado('statusTodoText', 'inactivo'); }

                            $modelSubseriesNew->estadoGdTrdSubserie	= $sgd_sbrd_estado;

                            if (!$modelSubseriesNew->save()) {
                                // $transaction->rollBack();
    
                                dd($modelSubseriesNew->getErrors());

                                // echo '<pre>';
                                // print_r($modelSubseriesNew->getErrors());
                                // echo '</pre>';
                                // echo '<br> ----- <br> ';
    
                            }                            
                        }
                    }              
                }
            }

            # Evalua e inserta en la tabla tipos documentales 
            $resultiposdocumentales = $tiposdocumentales->queryAll();
            if($resultiposdocumentales){
                foreach($resultiposdocumentales as $valTiposDoc) {

                    $modelTiposDocumentales = GdTrdTiposDocumentales::find()
                        ->where(['nombreTipoDocumental' => trim(strtolower($valTiposDoc['sgd_tpr_descrip']))])
                        ->andWhere(['homologacionGdTrdTiposDocumentales' => trim($valTiposDoc['sgd_tpr_codigo'])])
                        ->one();

                    if(!$modelTiposDocumentales){
                        
                        $modelTiposDocumentalesNew = new GdTrdTiposDocumentales();
                        $modelTiposDocumentalesNew->nombreTipoDocumental = trim(strtolower($valTiposDoc['sgd_tpr_descrip']));
                        $modelTiposDocumentalesNew->diasTramiteTipoDocumental = trim($valTiposDoc['sgd_tpr_termino']);
                        $modelTiposDocumentalesNew->homologacionGdTrdTiposDocumentales = trim($valTiposDoc['sgd_tpr_codigo']); 

                        if($valTiposDoc['sgd_tpr_estado'] == 1){
                            $sgd_tpr_estado = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                        
                        }else{ $sgd_tpr_estado = CgEstados::getCodigoEstado('statusTodoText', 'inactivo'); }

                        $modelTiposDocumentalesNew->estadoTipoDocumental = $sgd_tpr_estado;


                        if (!$modelTiposDocumentalesNew->save()) {
                            // $transaction->rollBack();

                            dd($modelTiposDocumentalesNew->getErrors());
                            // echo '<pre>';
                            // print_r($modelTiposDocumentalesNew->getErrors());
                            // echo '</pre>';
                            // echo '<br> ----- <br> ';

                        }

                    }else{
                        $modelTiposDocumentales->diasTramiteTipoDocumental = trim($valTiposDoc['sgd_tpr_termino']);
                        $modelTiposDocumentales->homologacionGdTrdTiposDocumentales = trim($valTiposDoc['sgd_tpr_codigo']); 
                        $modelTiposDocumentales->save();
                    }            
                }
            }

            # Evalua e inserta en la tabla matriz de relación 
            $resultmatrizrelacion = $matrizrelacion->queryAll();
            if($resultmatrizrelacion){
                foreach($resultmatrizrelacion as $valMatrizRel) {

                    $modelGdTrdDependencias = GdTrdDependencias::find()->where(['codigoGdTrdDependencia' => $valMatrizRel['depe_codi']]);
                    $modelGdTrdDependencias = $modelGdTrdDependencias->one();

                    $modelGdTrdSeries = GdTrdSeries::find()->where(['codigoGdTrdSerie' => str_pad($valMatrizRel['sgd_srd_codigo'], 2, '0', STR_PAD_LEFT)]);
                    $modelGdTrdSeries = $modelGdTrdSeries->one();

                    $modelGdTrdSubseries = GdTrdSubseries::find()->where(['codigoGdTrdSubserie' => str_pad($valMatrizRel['sgd_sbrd_codigo'], 2, '0', STR_PAD_LEFT), 'idGdTrdSerie' => $modelGdTrdSeries->idGdTrdSerie]);
                    $modelGdTrdSubseries = $modelGdTrdSubseries->one();

                    $modelGdTrdTiposDocumentales = GdTrdTiposDocumentales::find()->where(['homologacionGdTrdTiposDocumentales' => $valMatrizRel['sgd_tpr_codigo']]);
                    $modelGdTrdTiposDocumentales = $modelGdTrdTiposDocumentales->one();


                    if($modelGdTrdTiposDocumentales && $modelGdTrdSubseries && $modelGdTrdSeries){

                        $modelGdTrd = GdTrd::find()->where([
                            'idGdTrdDependencia' => $modelGdTrdDependencias->idGdTrdDependencia,
                            'idGdTrdSerie' => $modelGdTrdSeries->idGdTrdSerie,
                            'idGdTrdSubserie' => $modelGdTrdSubseries->idGdTrdSubserie,
                            'idGdTrdTipoDocumental' => $modelGdTrdTiposDocumentales->idGdTrdTipoDocumental,
                        ]);
                        $modelGdTrd = $modelGdTrd->one();
    
                        if(!$modelGdTrd){
                            
                            $modelGdTrdNew = new GdTrd(); 
                            $modelGdTrdNew->idGdTrdDependencia = $modelGdTrdDependencias->idGdTrdDependencia;                        
                            $modelGdTrdNew->idGdTrdSerie = $modelGdTrdSeries->idGdTrdSerie;
                            $modelGdTrdNew->idGdTrdSubserie = $modelGdTrdSubseries->idGdTrdSubserie;                        
                            $modelGdTrdNew->idGdTrdTipoDocumental = $modelGdTrdTiposDocumentales->idGdTrdTipoDocumental; 
                            $modelGdTrdNew->homologacionGdTrd = $valMatrizRel['sgd_mrd_codigo'];
                            $modelGdTrdNew->identificadorUnicoGdTrd = uniqid();
                            $modelGdTrdNew->versionGdTrd = 1;
                            // $modelGdTrdNew->save();
    
                            if(!$modelGdTrdNew->save()){

                                // $transaction->rollBack();

                                dd($modelGdTrdNew->getErrors());

                                // echo '<pre>';
                                // print_r($modelGdTrdNew->getErrors());
                                // echo '</pre>';
                                // echo '<br> ----- <br> ';
                            }                                               
                                                    
                        } 
                    }
                    
                }
                // die();
            }

            // $transaction->commit();

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
                ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas parametrización usuarios, 
     **/
    public static function procesamientoDatosUsuarios()
    {

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);
        $versionSO =  SELF::configuracionmigracion();

        # Tablas usuario
        # Consultamos las diferentes tablas de usuarios
        if(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo'] == 'Orfeo38'){
            $usuarios = $conexionOrfeo38->createCommand("select usua_nomb, depe_codi, usua_login, usua_email, usua_codi, usua_doc, usua_esta from usuario order by depe_codi asc");
        }else{
            $usuarios = $conexionOrfeo38->createCommand("select usua_nomb, depe_codi, usua_login, usua_email, usua_codi, cod_rol, usua_doc from usuario order by depe_codi asc");
        }

        try {

            # Evalua e inserta en la tabla dependencias 
            $resultusuarios = $usuarios->queryAll();
            if($resultusuarios){
                foreach($resultusuarios as $valUsuario) {

                    $modelUser = User::find()->where(['username' => strtolower($valUsuario['usua_login'])]);
                    $modelUser = $modelUser->one();

                    $modelUserDetalle = UserDetalles::find()->where(['documento' => strtolower($valUsuario['usua_doc'])]);
                    $modelUserDetalle = $modelUserDetalle->one();

		    if(!$modelUser && !$modelUserDetalle){

			//echo '<pre>';
			//print_r($valUsuario);
			//echo '</pre>';
			//echo ' ----------- </br> ';

                        //Inicio de la transacción
                        $transaction = Yii::$app->db->beginTransaction();

                        if(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo'] == 'Orfeo38'){
                            if($valUsuario['usua_codi'] == 1){ $idRol = Yii::$app->params['tipoUsuario']['Usuario Jefe']; }
                            else{ $idRol = Yii::$app->params['tipoUsuario']['Usuario Funcional']; }
                        }
                        else{
                            $modelRoles = Roles::findOne(['homologacionRoles' => trim($valUsuario['cod_rol'])]);
                            $idRol = $modelRoles->idRol;
                        }

                        $modelDependenciasId = GdTrdDependencias::findOne(['codigoGdTrdDependencia' => trim($valUsuario['depe_codi'])]);
                        
                        $modelUserNew = new User();
                        $modelUserNew->username = trim(strtolower($valUsuario['usua_login']));
                        $modelUserNew->email = strlen($valUsuario['usua_email']) > 0 ? trim(strtolower($valUsuario['usua_email'])) : 'sin correo';
                        $modelUserNew->idRol = $idRol;
                        $modelUserNew->ldap = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                        $modelUserNew->idUserTipo = $idRol;                        
                        $modelUserNew->idGdTrdDependencia = $modelDependenciasId->idGdTrdDependencia;
                        $modelUserNew->licenciaAceptada = CgEstados::getCodigoEstado('statusTodoText', 'activo');                        
                        $password = trim($valUsuario['usua_doc']);
                        $modelUserNew->setPassword($password);
                        $modelUserNew->generateAuthKey();
                        $modelUserNew->accessToken = $modelUserNew->generateAccessToken();
                        $modelUserNew->fechaVenceToken = date("Y-m-d",strtotime(date("Y-m-d")."+ ".Yii::$app->params['TimeExpireToken']." days"));
                        
                        if($valUsuario['usua_esta'] == 1 ){ $usua_esta = CgEstados::getCodigoEstado('statusTodoText', 'activo');}
                        else{ $usua_esta = CgEstados::getCodigoEstado('statusTodoText', 'inactivo'); }
                        
                        $modelUserNew->status = $usua_esta;

                        $modelUserOne = User::find()->where(['username' => $modelUserNew->username])->all();
                        if($modelUserOne && count($modelUserOne) >= 1){
                            $modelUserNew->username = trim(strtolower($valUsuario['usua_login'].'.'.count($modelUserOne)+1));
                        }

			echo '<pre>';
			print_r($modelUserNew);
			echo '</pre>';
			echo ' --------- </br>';


                        if($modelUserNew->save()){

                            $ltrim = ltrim($valUsuario['usua_nomb']); // elimina espacios al inicio de la cadena
                            $rtrim = rtrim($ltrim); // elimina espacios al final de la cadena
                            $explodeUser = explode(' ', $rtrim);

                            if(count($explodeUser) == 2){
                                $nombreUserDetalles = ucwords($explodeUser[0]);
                                $apellidoUserDetalles = ucwords($explodeUser[1]);
                            }
                            elseif(count($explodeUser) == 3){
                                $nombreUserDetalles = ucwords($explodeUser[0].' '.$explodeUser[1]);
                                $apellidoUserDetalles = ucwords($explodeUser[2]);
                            }
                            elseif(count($explodeUser) == 4){
                                $nombreUserDetalles = ucwords($explodeUser[0].' '.$explodeUser[1]);
                                $apellidoUserDetalles = ucwords($explodeUser[2].' '.$explodeUser[3]);
                            }
                            elseif(count($explodeUser) == 1){
                                $nombreUserDetalles = ucwords($explodeUser[0]);
                                $apellidoUserDetalles = '--';
                            }
                            else{
                                $nombreUserDetalles = 'sin datos';
                                $apellidoUserDetalles = 'sin datos';
                            }

                            $modelUserDetallesNew = new UserDetalles();
                            $modelUserDetallesNew->idUser = $modelUserNew->id;
                            $modelUserDetallesNew->nombreUserDetalles = ucwords($nombreUserDetalles);
                            $modelUserDetallesNew->apellidoUserDetalles = $apellidoUserDetalles != '' ? ucwords($apellidoUserDetalles) : '--';
                            $modelUserDetallesNew->documento = trim($valUsuario['usua_doc']);
                            $modelUserDetallesNew->idTipoIdentificacion = 1;
                            $modelUserDetallesNew->cargoUserDetalles = 'sin cargo';
                            $modelUserDetallesNew->creacionUserDetalles = date('Y-m-d H:i:s');
                            $modelUserDetallesNew->homologacionUser = $valUsuario['usua_codi'];
                            $modelUserDetallesNew->homologacionUserDepe = $valUsuario['depe_codi'];

                            if (!$modelUserDetallesNew->save()) {
                                $transaction->rollBack();
                                echo '<pre>';
                                print_r($modelUserDetallesNew->getErrors());
                                echo '</pre>';
                                echo ' <br> ------- <br>';
                            }

                        }
                        else{
                            $transaction->rollBack();
                            echo '<pre>';
                            print_r($modelUserNew->getErrors());
                            echo '</pre>';
                            echo ' <br> ------- <br>';

                            echo '<pre>';
                            print_r($valUsuario);
                            echo '</pre>';
                            echo '<br> ------ <br>';
                        }

                        $transaction->commit();
                    }                     
                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
                ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas parametrización nivelgeografico2, nivelgeografico3 y nivelgeografico1
     * genero_pqrs, rango_edades_pqrs y tipo_poblacion_pqrs 
     **/
    public static function procesamientoDatosParametrizacionMedios()
    {
        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);
        $errores[] = array();

        # Tablas medio_recepcion
        # Consultamos las diferentes tablas de medio_recepcion
        $medio_recepcion = $conexionOrfeo38->createCommand("select * from medio_recepcion");

        try {

            # Evalua e inserta en la tabla medio_recepcion 
            $resultmedio_recepcion = $medio_recepcion->queryAll();
            if($resultmedio_recepcion){
                foreach($resultmedio_recepcion as $valMedioRecepcion) {

                    # se busca primero si el cgMediosRecepcion existe, 
                    $modelMedioRecepcion = CgMediosRecepcion::find()->where("nombreCgMedioRecepcion like '%".ucwords($valMedioRecepcion['mrec_desc'])."%'")->one();
                    if(!$modelMedioRecepcion){
                        $modelMedioRecepcionNew = new CgMediosRecepcion;
                        $modelMedioRecepcionNew->nombreCgMedioRecepcion = ucwords($valMedioRecepcion['mrec_desc']);
                        $modelMedioRecepcionNew->homologacionCgMediosRecepcion = $valMedioRecepcion['mrec_codi'];

                        if(!$modelMedioRecepcionNew->save()){
                            echo 'modelousuario tramitador ';
                            echo '<pre>';
                            print_r($modelMedioRecepcionNew->getErrors());
                            echo '</pre>';
                            echo '<br> ------ <br> ';
                        }
                    }
                    else{
                        $modelMedioRecepcion->homologacionCgMediosRecepcion = $valMedioRecepcion['mrec_codi'];
                        $modelMedioRecepcion->save();  
                    }              
                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
                ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas parametrización de Radicados, 
     **/
    public static function procesamientoDatosRadicados()
    {

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);

        # Tablas radicado
        # Consultamos las diferentes tablas de radicado
        if(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo'] == 'Orfeo38'){
            $radicado = $conexionOrfeo38->createCommand("select radi_nume_radi, radi_fech_radi, tdoc_codi, radi_nume_hoja, radi_desc_anex, radi_usua_actu, radi_depe_actu, ra_asun, radi_usu_ante, radi_depe_radi, radi_usua_radi, radi_fech_doc, fech_vcmto, medio_m, radi_nume_deri from radicado order by radi_fech_radi asc");
        }else{
            $radicado = $conexionOrfeo38->createCommand("select radi_nume_radi, radi_fech_radi, tdoc_codi, radi_nume_hoja, radi_desc_anex, radi_usua_actu, radi_depe_actu, ra_asun, radi_usu_ante, radi_depe_radi, radicado_referencia_cliente, radi_usua_radi, radi_fech_doc, fech_vcmto, medio_m, radi_estado_pqrs, descripcion_asunto_pqrs, radi_nume_deri from radicado order by radi_fech_radi asc");
        }
        
        try {

            // $file = fopen("/var/www/html/ng_backend/api/web/bodega/bitacoras/errore_migracion.txt", "w");

            # Evalua e inserta en la tabla radicado 
            $resultradicado = $radicado->queryAll();
            if($resultradicado){
                foreach($resultradicado as $valRadicado) {

                    // echo '<pre> valRadicado ';
                    // print_r($valRadicado);
                    // echo '</pre>';
                    // echo ' <br> ------- <br>';

                    $modelRadiRadicados = RadiRadicados::find()->where(['numeroRadiRadicado' => trim($valRadicado['radi_nume_radi'])])->one();
                    
                    if(!$modelRadiRadicados){

                        /** Consulta la TRD del radicado **/
                        $sgd_rdf_retdocf = $conexionOrfeo38->createCommand("select sgd_mrd_codigo from sgd_rdf_retdocf where radi_nume_radi=".trim($valRadicado['radi_nume_radi'])."");
                        $resultrRdf = $sgd_rdf_retdocf->queryOne();

                        if(isset($resultrRdf['sgd_mrd_codigo'])){
                            $modelGdTrd = GdTrd::find()->where(['homologacionGdTrd' => $resultrRdf['sgd_mrd_codigo']])->one();
                            if($modelGdTrd){
                                $idGdTrdSerie = $modelGdTrd->idGdTrdSerie;
                                $idGdTrdSubserie = $modelGdTrd->idGdTrdSubserie;
                            }else{
                                $idGdTrdSerie = ngConfigs::findOne(['name' =>  'NrrSerieExpediente'])->value;
                                $idGdTrdSubserie = ngConfigs::findOne(['name' =>  'NrrSubserieExpediente'])->value;
                            }
                            
                        }else{
                            $idGdTrdSerie = ngConfigs::findOne(['name' =>  'NrrSerieExpediente'])->value;
                            $idGdTrdSubserie = ngConfigs::findOne(['name' =>  'NrrSubserieExpediente'])->value;
                        }
                        
                        /** Identificación del usuario con base al usuario radicador (creador)**/
                        $usuarioCreador = $conexionOrfeo38->createCommand("select usua_login from usuario where usua_codi=".$valRadicado['radi_usua_radi']." and depe_codi=".$valRadicado['radi_depe_radi']."");
                        $resultUsuarioCreador = $usuarioCreador->queryOne();

                        if(!$resultUsuarioCreador){                           
                            // fwrite($file, "El usuario creador usua_codi: " .$valRadicado['radi_usua_radi']. ' depe_codi: '.$valRadicado['radi_depe_radi'].' no existe '. PHP_EOL);                                                     else { 
                            $userNameMigracion = User::findOne(['username' => Yii::$app->params['userNameMigracion']]);
                            $modelUserCreadorId = $userNameMigracion->id; 
                            $modelUserCreadorIdGdTrdDep = $userNameMigracion->idGdTrdDependencia; 
                        }
                        else{
                            // validar que hacer cuando hay un usuario tiene correo repetido
                            $modelUserCreador = User::findOne(['username' => trim(strtolower($resultUsuarioCreador['usua_login']))]);
                            if($modelUserCreador){ 
                                $modelUserCreadorId = $modelUserCreador->id;
                                $modelUserCreadorIdGdTrdDep = $modelUserCreador->idGdTrdDependencia; 
                            } 
                            else { 
                                $userNameMigracion = User::findOne(['username' => Yii::$app->params['userNameMigracion']]);
                                $modelUserCreadorId = $userNameMigracion->id; 
                                $modelUserCreadorIdGdTrdDep = $userNameMigracion->idGdTrdDependencia; 
                            }
                        }

                        // echo '<pre> modelUserCreadorId '.$modelUserCreadorId.' -- modelUserCreadorIdGdTrdDep '.$modelUserCreadorIdGdTrdDep;
                        // echo ' <br> ------- <br>';

                        /** Identificación del usuario con base al usuario tramitador (responsable)**/
                        $usuarioTramitador = $conexionOrfeo38->createCommand("select usua_login from usuario where usua_codi=".$valRadicado['radi_usua_actu']." and depe_codi=".$valRadicado['radi_depe_actu']."");
                        $resultUsuarioTramitador = $usuarioTramitador->queryOne(); 

                        if(!$resultUsuarioTramitador){                           
                            // fwrite($file, "El usuario tramitador usua_codi: " .$valRadicado['radi_usua_actu']. ' depe_codi: '.$valRadicado['radi_depe_actu'].' no existe '. PHP_EOL);                                                     
                            $userNameMigracion = User::findOne(['username' => Yii::$app->params['userNameMigracion']]);
                            $modelUserTramitadorId = $userNameMigracion->id; 
                            $modelUserTramitadorIdGdTrdDep = $userNameMigracion->idGdTrdDependencia; 
                        }
                        else{
                            // validar que hacer cuando hay un usuario tiene correo repetido
                            $modelUserTramitador = User::findOne(['username' => trim(strtolower($resultUsuarioTramitador['usua_login']))]);
                            if($modelUserTramitador){ 
                                $modelUserTramitadorId = $modelUserTramitador->id;
                                $modelUserTramitadorIdGdTrdDep = $modelUserTramitador->idGdTrdDependencia; 
                            } 
                            else { 
                                $userNameMigracion = User::findOne(['username' => Yii::$app->params['userNameMigracion']]);
                                $modelUserTramitadorId = $userNameMigracion->id; 
                                $modelUserTramitadorIdGdTrdDep = $userNameMigracion->idGdTrdDependencia; 
                            }
                        }

                        // echo '<pre> modelUserTramitadorId '.$modelUserTramitadorId.' -- modelUserTramitadorIdGdTrdDep '.$modelUserTramitadorIdGdTrdDep;
                        // echo ' <br> ------- <br>';

                        /** Si llega información del usuario anterior se consulta y se obtiene el id para asociarlo al radicado */
                        if(isset($valRadicado['radi_usu_ante'])){
                            $modelUserAnterior = User::findOne(['username' => trim(strtolower($valRadicado['radi_usu_ante']))]);
                            
                            if($modelUserAnterior){ $usuarioAnterior = $modelUserAnterior->id; }
                            else{ $usuarioAnterior = null; }
                            
                        }
                        else{ $usuarioAnterior = null; }

                        // echo '<pre> usuarioAnterior '.$usuarioAnterior;
                        // echo ' <br> ------- <br>';

                        $modelTipoDoc = GdTrdTiposDocumentales::find()->where(['homologacionGdTrdTiposDocumentales' => $valRadicado['tdoc_codi']])->one();

                        // echo '<pre> modelTipoDoc ';
                        // print_r($modelTipoDoc);
                        // echo '</pre>';
                        // echo ' <br> ------- <br>';

                        if($valRadicado['medio_m'] == ''){ $medio_m = Yii::$app->params['CgMedioRecepcionNumber']['asisgancionSistema']; }
                        else{ 
                            $modelMedios = CgMediosRecepcion::findOne(['homologacionCgMediosRecepcion' => $valRadicado['medio_m']]);
                            $medio_m = $modelMedios->idCgMedioRecepcion; 
                        }

                        // echo '<pre> medio_m '.$medio_m;
                        // echo ' <br> ------- <br>';

                        //Inicio de la transacción
                        $transaction = Yii::$app->db->beginTransaction();

                        // Para obtener la información del radicado padre y asociarlo al radicado hijo
                        if($valRadicado['radi_nume_deri'] != ''){

                            if(strlen($valRadicado['radi_nume_deri']) > 14){
                                $radi_nume_deri = str_split($valRadicado['radi_nume_deri'], 4);                                
                                $depe = substr($radi_nume_deri[1], 1);
                                $valRadicado['radi_nume_deri'] = $radi_nume_deri[0].$depe.$radi_nume_deri[2].$radi_nume_deri[3];
                            }

                            $modelRadicadoPadre = RadiRadicados::find()->where(['numeroRadiRadicado' => $valRadicado['radi_nume_deri']]);
                            $modelRadicadoPadre = $modelRadicadoPadre->one();

                            if($modelRadicadoPadre){
                                $asuntoRad = $modelRadicadoPadre->asuntoRadiRadicado;
                                $fechaRad = $modelRadicadoPadre->creacionRadiRadicado;
                                $fechaVen = $modelRadicadoPadre->fechaVencimientoRadiRadicados;
                            }
                            else{
                                $asuntoRad = $valRadicado['ra_asun'] != '' ? trim($valRadicado['ra_asun']) : 'sin asunto';
                                $fechaRad = $valRadicado['radi_fech_radi'];
                                $fechaVen = $valRadicado['radi_fech_radi'];
                            }
                        }
                        else{
                            $asuntoRad = $valRadicado['ra_asun'] != '' ? trim($valRadicado['ra_asun']) : 'sin asunto';
                            $fechaRad = $valRadicado['radi_fech_radi'];
                            $fechaVen = $valRadicado['radi_fech_radi'];
                        }

                        $modelRadiRadicadoNew = new RadiRadicados();
                        $modelRadiRadicadoNew->numeroRadiRadicado = trim($valRadicado['radi_nume_radi']);
                        $modelRadiRadicadoNew->asuntoRadiRadicado = $asuntoRad;
                        $modelRadiRadicadoNew->idTrdTipoDocumental = isset($modelTipoDoc->idGdTrdTipoDocumental) ? $modelTipoDoc->idGdTrdTipoDocumental : 0;
                        $modelRadiRadicadoNew->foliosRadiRadicado = $valRadicado['radi_nume_hoja'];
                        $modelRadiRadicadoNew->descripcionAnexoRadiRadicado = $valRadicado['radi_desc_anex'];
                        $modelRadiRadicadoNew->idCgMedioRecepcion = $medio_m;
                        $modelRadiRadicadoNew->fechaDocumentoRadiRadicado = $valRadicado['radi_fech_doc'];
                        $modelRadiRadicadoNew->observacionRadiRadicado = isset($valRadicado['descripcion_asunto_pqrs']) ? $valRadicado['descripcion_asunto_pqrs'] : null;
                        $modelRadiRadicadoNew->radicadoOrigen = isset($valRadicado['radicado_referencia_cliente']) ? $valRadicado['radicado_referencia_cliente'] : null;
                        $modelRadiRadicadoNew->idGdTrdSerie = $idGdTrdSerie;
                        $modelRadiRadicadoNew->idGdTrdSubserie = $idGdTrdSubserie;
                        $modelRadiRadicadoNew->user_idCreador = $modelUserCreadorId;
                        $modelRadiRadicadoNew->idTrdDepeUserCreador = $modelUserCreadorIdGdTrdDep;
                        $modelRadiRadicadoNew->user_idTramitadorOld = $usuarioAnterior;
                        $modelRadiRadicadoNew->fechaVencimientoRadiRadicados = $fechaVen;
                        $modelRadiRadicadoNew->isRadicado = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                        $idCgTipoRadicado = CgTiposRadicados::findOne(['codigoCgTipoRadicado' => substr($modelRadiRadicadoNew->numeroRadiRadicado, -1)]);
                        $modelRadiRadicadoNew->idCgTipoRadicado = $idCgTipoRadicado->idCgTipoRadicado;
                        $modelRadiRadicadoNew->creacionRadiRadicado	 = $fechaRad;

                        if($modelRadiRadicadoNew->save()){

                            // Valida el responsable del radicado y lo asocia (usuarios tramitadores)
                            $radiResponsablesNew = new RadiResponsables();
                            $radiResponsablesNew->idRadiRadicado = $modelRadiRadicadoNew->idRadiRadicado;
                            $radiResponsablesNew->idDepeRadiResponsables = $modelUserTramitadorIdGdTrdDep;
                            $radiResponsablesNew->idUsersRadiResponsables = $modelUserTramitadorId;
                            $radiResponsablesNew->creacionRadiResponsables = $modelRadiRadicadoNew->creacionRadiRadicado;

                            if(!$radiResponsablesNew->save()){
                                $transaction->rollBack();
                                echo '<pre>';
                                print_r($radiResponsablesNew->getErrors());
                                echo '</pre>';
                                echo ' <br> ------- <br>';
                            }
                            else{

                                /** Consulta la TRD del radicado **/
                                $sgd_dir_drecciones = $conexionOrfeo38->createCommand("select sgd_oem_codigo, sgd_ciu_codigo, sgd_esp_codi, radi_nume_radi, id, sgd_doc_fun from sgd_dir_drecciones where radi_nume_radi=".trim($valRadicado['radi_nume_radi']));
                                $resultrDirecciones = $sgd_dir_drecciones->queryOne();

                                // Si el radicado tiene información del remitente/destinatario
                                if($resultrDirecciones){

                                    if( isset($resultrDirecciones['sgd_oem_codigo'])){
                                        $idCliente = Clientes::findOne(['homologacionCodiOemClientes' => $resultrDirecciones['sgd_oem_codigo']]);
                                        if($idCliente){ $idRadiPersona = $idCliente->idCliente; }
                                        else{
                                            $idCliente = Clientes::findOne(['numeroDocumentoCliente' => '000111222']);
                                            $idRadiPersona = $idCliente->idCliente;
                                        }                                        
                                        $idTipoPersona = 1;
                                    }
                                    elseif(isset($resultrDirecciones['sgd_ciu_codigo'])){
                                        $idCliente = Clientes::findOne(['homologacionCodiCiuClientes' => $resultrDirecciones['sgd_ciu_codigo']]);
                                        if($idCliente){  $idRadiPersona = $idCliente->idCliente; }
                                        else{
                                            $idCliente = Clientes::findOne(['numeroDocumentoCliente' => '000111222']);
                                            $idRadiPersona = $idCliente->idCliente;
                                        }                                        
                                        $idTipoPersona = 1;
                                    }
                                    elseif(isset($resultrDirecciones['sgd_esp_codi'])){
                                        $idCliente = Clientes::findOne(['homologacionCodiBogClientes' => $resultrDirecciones['sgd_esp_codi']]);
                                        if($idCliente){  $idRadiPersona = $idCliente->idCliente;  }
                                        else{
                                            $idCliente = Clientes::findOne(['numeroDocumentoCliente' => '000111222']);
                                            $idRadiPersona = $idCliente->idCliente;
                                        }                                        
                                        $idTipoPersona = 1;
                                    }
                                    elseif(isset($resultrDirecciones['sgd_doc_fun'])){
                                        $idUser = UserDetalles::findOne(['documento' => $resultrDirecciones['sgd_doc_fun']]);
                                        if($idUser){
                                            $idRadiPersona = $idUser->idUser;
                                            $idTipoPersona = 2;
                                        }
                                        else{
                                            $idUser = User::findOne(['username' => Yii::$app->params['userNameMigracion']]);
                                            $idRadiPersona = $idUser->id; 
                                            $idTipoPersona = 2;
                                        }                                        
                                    }
                                }
                                else{
                                    $idCliente = Clientes::findOne(['numeroDocumentoCliente' => '000111222']);
                                    $idRadiPersona = $idCliente->idCliente;
                                    $idTipoPersona = 1;
                                }

                                // Valida el remitente/destinatario del radicado
                                $radiRemitentesNew = new RadiRemitentes();
                                $radiRemitentesNew->idRadiRadicado = $modelRadiRadicadoNew->idRadiRadicado;
                                $radiRemitentesNew->idRadiPersona = $idRadiPersona;
                                $radiRemitentesNew->idTipoPersona = $idTipoPersona;
                                $radiRemitentesNew->crearRadiRemitente = $modelRadiRadicadoNew->creacionRadiRadicado;

                                if(!$radiRemitentesNew->save()){
                                    $transaction->rollBack();
                                    echo '<pre>';
                                    print_r($radiRemitentesNew->getErrors());
                                    echo '</pre>';
                                    echo ' <br> ------- <br>';
                                }

                                // Se valida si el radicado es un radicado de respuesta si es asi, se guarda en orfeo como 
                                // radicado asociado
                                if($valRadicado['radi_nume_deri'] != '' && isset($modelRadicadoPadre->idRadiRadicado)){
                                  
                                    $radiRadicadosAsociadosNew = new RadiRadicadosAsociados();
                                    $radiRadicadosAsociadosNew->idRadiCreado = $modelRadiRadicadoNew->idRadiRadicado;
                                    $radiRadicadosAsociadosNew->idRadiAsociado = $modelRadicadoPadre->idRadiRadicado;
                                    $radiRadicadosAsociadosNew->creacionRadicadoAsociado = $modelRadiRadicadoNew->creacionRadiRadicado;

                                    if(!$radiRadicadosAsociadosNew->save()){
                                        $transaction->rollBack();
                                        echo '<pre>';
                                        print_r($radiRadicadosAsociadosNew->getErrors());
                                        echo '</pre>';
                                        echo ' <br> ------- <br>';
                                    }

                                    $modelRadiRadicadoNew->idRadiRadicadoPadre = $modelRadicadoPadre->idRadiRadicado;
                                    $modelRadiRadicadoNew->isRadicado = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                                    $modelRadiRadicadoNew->save();

                                }
                            }

                            $transaction->commit();
                            // fclose($file);

                        }else{
                            $transaction->rollBack();
                            echo '<pre>';
                            print_r($modelRadiRadicadoNew->getErrors());
                            echo '</pre>';
                            echo ' <br> ------- <br>';
                        }
                    }
                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
                ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas parametrización de log de auditoria radicado, 
     **/
    public static function procesamientoDatosLogAuditoria(){

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);

        # Tablas hist_eventos
        # Consultamos las diferentes tablas de hist_eventos
        $hist_eventos = $conexionOrfeo38->createCommand("select id, depe_codi, hist_fech, usua_codi, radi_nume_radi, hist_obse, sgd_ttr_codigo from hist_eventos where id > 388590 order by id asc ");
        
        try {

            # Evalua e inserta en la tabla radicado 
            $resulthist_eventos = $hist_eventos->queryAll();
            if($resulthist_eventos){
                foreach($resulthist_eventos as $valHistEventos) {

                    $RadiLogRadicadosVal = RadiLogRadicados::findOne(['homologacionIdLogRadicados' => $valHistEventos['id']]);
                    if(!$RadiLogRadicadosVal){

                        // se busca el numero de radicado al que se le va a cargar el log o la trazabilidad
                        $modelRadiRadicados = RadiRadicados::find()->where(['numeroRadiRadicado' => trim($valHistEventos['radi_nume_radi'])])->one();
                        if($modelRadiRadicados){

                            $idRadiRadicado = $modelRadiRadicados->idRadiRadicado;

                            // Buscamos el usuario con la homologación que se hizo
                            $userDetalle = UserDetalles::find()->where(['homologacionUser' => trim($valHistEventos['usua_codi']), 'homologacionUserDepe' => trim($valHistEventos['depe_codi'])]);
                            $userDetalle = $userDetalle->one();
                            if(isset($userDetalle)){ 
                                $idUser = $userDetalle->idUser; 
                                $idDependencia = $userDetalle->user->idGdTrdDependencia; 
                            }
                            else{
                                $user = User::findOne(['username' => Yii::$app->params['userNameMigracion']]);
                                $idUser = $user->id;
                                $idDependencia = $user->idGdTrdDependencia; 
                            }

                            // buscamos ahora el codigo de la transacción con la homologación
                            $modelTranscciones = CgTransaccionesRadicados::findOne(['homologacionCgTransaccionesRadicados' => trim($valHistEventos['sgd_ttr_codigo'])]);
                            if($modelTranscciones){ $idTransaccion = $modelTranscciones->idCgTransaccionRadicado; }

                            $RadiLogRadicados = RadiLogRadicados::findOne(['homologacionIdLogRadicados' => $valHistEventos['id']]);
                            if(!$RadiLogRadicados){

                                echo '<pre>';
                                print_r($valHistEventos);
                                echo '</pre>';
                                echo '<br> ------ <br>';

                                // se valida la observación que llega para pasarla en la trasabilidad
                                if(strlen(trim($valHistEventos['hist_obse'])) > 0){
                                    $observaciones = trim(preg_replace('/\s+/', ' ', $valHistEventos['hist_obse']));
                                }else{
                                    $observaciones = 'no llego observación del orfeo anterior';
                                }

                                $modelLog = new RadiLogRadicados();
                                $modelLog->idUser = $idUser;
                                $modelLog->idDependencia = $idDependencia;
                                $modelLog->idRadiRadicado = $idRadiRadicado;
                                $modelLog->idTransaccion = $idTransaccion;
                                $modelLog->observacionRadiLogRadicado = $observaciones;
                                $modelLog->fechaRadiLogRadicado = $modelRadiRadicados->creacionRadiRadicado;
                                $modelLog->homologacionIdLogRadicados = $valHistEventos['id'];

                                // echo '<pre>';
                                // print_r($modelLog);
                                // echo '</pre>';

                                if(!$modelLog->save())  {
                                    echo '<pre>';
                                    print_r($modelLog->getErrors());
                                    echo '</pre>';
                                    echo ' <br> ------- <br>';
                                } 
                            }

                        }

                    }

                }
                
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
            ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas parametrización de los anexos y los documentos principales, 
     **/
    public static function procesamientoDatosAnexosyDocsprincipales(){

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);

        # Tablas anexos
        # Consultamos las diferentes tablas de anexos
        $anexos = $conexionOrfeo38->createCommand("select * from anexos where radi_nume_salida <> 20089000000021 order by id asc");
        
        try {

            # Evalua e inserta en la tabla radicado 
            $resultanexos = $anexos->queryAll();
            if($resultanexos){
                foreach($resultanexos as $valAnexos) {

                    if($valAnexos['radi_nume_salida'] == ''){

                        // se busca el numero de radicado al que se le va a cargar el anrxo
                        $modelRadiRadicados = RadiRadicados::find()->where(['numeroRadiRadicado' => trim($valAnexos['anex_radi_nume'])])->one();
                        if($modelRadiRadicados){
                            
                            $pathUploadFile = Yii::getAlias('@webroot')                            
                                . "/" .  Yii::$app->params['bodegaRadicados']
                                . "/" . substr($valAnexos['radi_nume_salida'], 0, 4)                            
                                . "/" . substr($valAnexos['radi_nume_salida'], 4, 3)
                                . "/docs/"
                            ;

                            if(isset($valAnexos['anex_desc']) && $valAnexos['anex_desc'] != ''){
                                $descripcion = trim($valAnexos['anex_desc']);
                            }else{
                                $descripcion = 'sin descripción de anexos desde el orfeo anterior';
                            }

                            // Buscamos el usuario con la homologación que se hizo
                            $modelUser = User::find()->where(['username' => strtolower($valAnexos['anex_creador'])])->one();
                            if(isset($modelUser)){ 
                                $idUser = $modelUser->id; 
                                $idDependencia = $modelUser->idGdTrdDependencia; 
                            }
                            else{
                                $user = User::findOne(['username' => Yii::$app->params['userNameMigracion']]);
                                $idUser = $user->id;
                                $idDependencia = $user->idGdTrdDependencia; 
                            }

                            $modelRadiDocumentos = RadiDocumentos::findOne(['homologacionIdRadiDocumentos' => $valAnexos['id']]);
                            if(!$modelRadiDocumentos){

                                if(strlen($valAnexos['anex_nomb_archivo']) > 1){
                                    $anex_nomb_archivo = trim($valAnexos['anex_nomb_archivo']);
                                    $explodeExt = explode('.', $valAnexos['anex_nomb_archivo']);
                                    $estadoExt = $explodeExt[1];
                                }else{
                                    $anex_nomb_archivo = 'sin documento desde el orfeo anterior';
                                    $estadoExt = 'sin extensión';
                                }

                                $modelDocumentoNew = new RadiDocumentos();
                                $modelDocumentoNew->nombreRadiDocumento = $anex_nomb_archivo;                       
                                $modelDocumentoNew->rutaRadiDocumento = $pathUploadFile;                   
                                $modelDocumentoNew->extencionRadiDocumento =  $estadoExt;
                                $modelDocumentoNew->idRadiRadicado = $modelRadiRadicados->idRadiRadicado;
                                $modelDocumentoNew->idGdTrdTipoDocumental = $modelRadiRadicados->idGdTrdTipoDocumental;
                                $modelDocumentoNew->descripcionRadiDocumento = $descripcion;
                                $modelDocumentoNew->idUser = $idUser;
                                $modelDocumentoNew->numeroRadiDocumento = $valAnexos['anex_numero'];
                                $modelDocumentoNew->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                                $modelDocumentoNew->creacionRadiDocumento = $valAnexos['anex_radi_fech'];
                                $modelDocumentoNew->isPublicoRadiDocumento = Yii::$app->params['SiNoText']['Si'];
                                $modelDocumentoNew->tamanoRadiDocumento = $valAnexos['anex_tamano'] . ' KB';
                                $modelDocumentoNew->homologacionIdRadiDocumentos = $valAnexos['id'] . ' KB';

                                if(!$modelDocumentoNew->save()){
                                    echo '<pre>';
                                    print_r($modelDocumentoNew->getErrors());
                                    echo '</pre>';
                                    echo ' <br> ------- <br>';
                                }

                            }
                        }
                    }
                    else{

                        // se busca el numero de radicado al que se le va a cargar el documento principal, esto se maneja asi
                        // porque para ng los documentos se guardar de forma independiente
                        $modelRadiRadicados = RadiRadicados::find()->where(['numeroRadiRadicado' => trim($valAnexos['radi_nume_salida'])])->one();
                        if($modelRadiRadicados){
                            
                            $pathUploadFile = Yii::getAlias('@webroot')                            
                                . "/" .  Yii::$app->params['bodegaRadicados']
                                . "/" . substr($valAnexos['radi_nume_salida'], 0, 4)                            
                                . "/" . substr($valAnexos['radi_nume_salida'], 4, 3)
                                . "/docs/"
                            ;

                            if(isset($valAnexos['anex_desc']) && $valAnexos['anex_desc'] != ''){
                                $descripcion = trim($valAnexos['anex_desc']);
                            }else{
                                $descripcion = 'sin descripción de anexos desde el orfeo anterior';
                            }

                            // Buscamos el usuario con la homologación que se hizo
                            $modelUser = User::find()->where(['username' => strtolower($valAnexos['anex_creador'])])->one();
                            if($modelUser){ 
                                $idUser = $modelUser->id; 
                                $idDependencia = $modelUser->idGdTrdDependencia; 
                            }
                            else{
                                $user = User::findOne(['username' => Yii::$app->params['userNameMigracion']]);
                                $idUser = $user->id;
                                $idDependencia = $user->idGdTrdDependencia; 
                            }
                        
                            $modelRadiDocumentosPrincipales = RadiDocumentosPrincipales::findOne(['homologacionIdRadiDocumentosPrincipales' => $valAnexos['id']]);
                            if(!$modelRadiDocumentosPrincipales){

                                if(strlen($valAnexos['anex_nomb_archivo']) > 1){
                                    $anex_nomb_archivo = trim($valAnexos['anex_nomb_archivo']);
                                    $explodeExt = explode('.', $valAnexos['anex_nomb_archivo']);
                                    $estadoExt = $explodeExt[1];
                                    $rutaRadiDocumentoPrincipal = $pathUploadFile.trim($valAnexos['anex_nomb_archivo']);
                                }else{
                                    $anex_nomb_archivo = 'sin documento desde el orfeo anterior';
                                    $rutaRadiDocumentoPrincipal = 'sin ruta del documento';
                                    $estadoExt = 'sin extensión';
                                }

                                # Se crea un nuevo registro del documento con extensión docx
                                $modelDocumentosPrincipalesNew = new RadiDocumentosPrincipales;
                                $modelDocumentosPrincipalesNew->idRadiRadicado                  = $modelRadiRadicados->idRadiRadicado;
                                $modelDocumentosPrincipalesNew->idUser                          = $idUser;
                                $modelDocumentosPrincipalesNew->nombreRadiDocumentoPrincipal    = $anex_nomb_archivo;
                                $modelDocumentosPrincipalesNew->rutaRadiDocumentoPrincipal      = $rutaRadiDocumentoPrincipal;
                                $modelDocumentosPrincipalesNew->extensionRadiDocumentoPrincipal = $estadoExt;
                                $modelDocumentosPrincipalesNew->imagenPrincipalRadiDocumento    = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                                $modelDocumentosPrincipalesNew->tamanoRadiDocumentoPrincipal    = $valAnexos['anex_tamano'] . ' KB';
                                $modelDocumentosPrincipalesNew->creacionRadiDocumentoPrincipal  = $valAnexos['anex_radi_fech'];
                                $modelDocumentosPrincipalesNew->estadoRadiDocumentoPrincipal    = CgEstados::getCodigoEstado('statusDocsPrincipales', 'Combinado');
                                $modelDocumentosPrincipalesNew->idRadiRespuesta                 = $modelRadiRadicados->idRadiRadicado;
                                $modelDocumentosPrincipalesNew->homologacionIdRadiDocumentosPrincipales = $valAnexos['id'] . ' KB';

                                if(!$modelDocumentosPrincipalesNew->save()){
                                    echo '<pre>';
                                    print_r($modelDocumentosPrincipalesNew->getErrors());
                                    echo '</pre>';
                                    echo ' <br> ------- <br>';
                                }
                            }
                        }
                    }
                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
            ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }        
    }

    /** 
     * Procesa migración de tablas parametrización de los anexos y los documentos principales, PENDIENTE HACER
     **/
    public static function procesamientoDatosAnexosRadicado(){

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);

        # Tablas imagenes principales
        # Consultamos las diferentes tablas de imagenes principales
        $imgPrincipales = $conexionOrfeo38->createCommand("select id, radi_nume_radi, radi_path, radi_desc_anex from radicado order by id asc");
        
        try {

            # Evalua e inserta en la tabla radicado 
            $resultImgPrincipales = $imgPrincipales->queryAll();
            if($resultImgPrincipales){
                foreach($resultImgPrincipales as $valImgPrincipales) {

                        // se busca el numero de radicado al que se le va a cargar el anrxo
                        $modelRadiRadicados = RadiRadicados::find()->where(['numeroRadiRadicado' => trim($valImgPrincipales['radi_nume_radi'])])->one();
                        if($modelRadiRadicados){

                            if(strlen(trim($valImgPrincipales['radi_path'])) > 0){                              

                                $modelRadiDocumentos = RadiDocumentos::findOne(['homologacionIdRadiDocumentos' => $valImgPrincipales['id']]);
                                if(!$modelRadiDocumentos){

                                    // echo '<pre> valImgPrincipales ';
                                    // print_r($valImgPrincipales);
                                    // echo '</pre>';

                                    $explodeRuta = explode('/', $valImgPrincipales['radi_path']);

                                    // echo '<pre> explodeRuta ';
                                    // print_r($explodeRuta);
                                    // echo '</pre>';

                                    if(count($explodeRuta) > 4){
                                        $rutaDocumento = $explodeRuta[1].'/'.$explodeRuta[2].'/'.$explodeRuta[3];
                                        $nombreDocumento = $explodeRuta[4];
                                    }
                                    elseif(count($explodeRuta) == 4){
                                        $rutaDocumento = $explodeRuta[1].'/'.$explodeRuta[2];
                                        $nombreDocumento = $explodeRuta[3];
                                    }
                                    else{
                                        $rutaDocumento = $explodeRuta[0].'/'.$explodeRuta[1];
                                        $nombreDocumento = $explodeRuta[2];
                                    }

                                    $pathUploadFile = Yii::getAlias('@webroot')
                                        . "/" .Yii::$app->params['bodegaRadicados']
                                        . '/' .$rutaDocumento;

                                    if(isset($valImgPrincipales['radi_desc_anex']) && $valImgPrincipales['radi_desc_anex'] != ''){
                                        $descripcion = trim($valImgPrincipales['radi_desc_anex']);
                                    }else{
                                        $descripcion = 'sin descripción de anexos desde el orfeo anterior';
                                    }
                                
                                    if(strlen($nombreDocumento) > 1){
                                        $anex_nomb_archivo = trim($nombreDocumento);
                                        $explodeExt = explode('.', $anex_nomb_archivo);
                                        $estadoExt = $explodeExt[1];

                                        $dk2 = str_replace("/dk2/", "/var/", $pathUploadFile.'/'.$anex_nomb_archivo);
                                        $rutaDoc = str_replace("/dk2/", "/var/", $pathUploadFile);

                                        if(file_exists($dk2)){ $tamaño = getimagesize($dk2); }
                                        else{ $tamaño = '0'; }                                    
                                        
                                    }else{
                                        $anex_nomb_archivo = 'sin documento desde el orfeo anterior';
                                        $estadoExt = 'sin extensión';
                                        $tamaño = '0';
                                        $rutaDoc = str_replace("/dk2/", "/var/", $pathUploadFile);
                                    }
                                    
                                    $modelDocumentoNew = new RadiDocumentos();
                                    $modelDocumentoNew->nombreRadiDocumento = $anex_nomb_archivo;                       
                                    $modelDocumentoNew->rutaRadiDocumento = $rutaDoc.'/';                   
                                    $modelDocumentoNew->extencionRadiDocumento =  $estadoExt;
                                    $modelDocumentoNew->idRadiRadicado = $modelRadiRadicados->idRadiRadicado;
                                    $modelDocumentoNew->idGdTrdTipoDocumental = $modelRadiRadicados->idTrdTipoDocumental;
                                    $modelDocumentoNew->descripcionRadiDocumento = $descripcion;
                                    $modelDocumentoNew->idUser = $modelRadiRadicados->user_idCreador;
                                    $modelDocumentoNew->numeroRadiDocumento = 1;
                                    $modelDocumentoNew->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                                    $modelDocumentoNew->creacionRadiDocumento = $modelRadiRadicados->creacionRadiRadicado;
                                    $modelDocumentoNew->isPublicoRadiDocumento = Yii::$app->params['SiNoText']['Si'];
                                    $modelDocumentoNew->tamanoRadiDocumento = $tamaño . ' KB';
                                    $modelDocumentoNew->homologacionIdRadiDocumentos = $valImgPrincipales['id'];                                

                                    // echo '<pre> modelDocumentoNew ';
                                    // print_r($modelDocumentoNew);
                                    // echo '</pre>';

                                    if(!$modelDocumentoNew->save()){
                                        echo '<pre>';
                                        print_r($modelDocumentoNew->getErrors());
                                        echo '</pre>';
                                        echo ' <br> ------- <br>';
                                    }

                                }

                            }

                        }
                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
            ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }        
    }

    /** 
     * Procesa migración de tablas parametrización de radicados informados, 
     **/
    public static function procesamientoDatosInformados(){

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);

        # Tablas informados
        # Consultamos las diferentes tablas de informados
        $informados = $conexionOrfeo38->createCommand("select * from informados order by radi_nume_radi asc");
        
        try {

            # Evalua e inserta en la tabla radicado 
            $resultinformados = $informados->queryAll();
            if($resultinformados){
                foreach($resultinformados as $valInformados) {

                    $modelRadiRadicados = RadiRadicados::find()->where(['numeroRadiRadicado' => trim($valInformados['radi_nume_radi'])])->one();
                    if($modelRadiRadicados){

                        // Buscamos el usuario a quien se informa
                        $modelUserDetalles = UserDetalles::find()->where(['documento' => $valInformados['usua_doc']])->one();
                        if($modelUserDetalles){ 
                            $idUser = $modelUserDetalles->idUser; 
                        }
                        else{
                            $user = User::findOne(['username' => Yii::$app->params['userNameMigracion']]);
                            $idUser = $user->id;
                        }

                        $modelInformados = RadiInformados::findOne(['creacionRadiInformado' => $valInformados['info_fech'], 'idRadiRadicado' => $modelRadiRadicados->idRadiRadicado]);
                        if(!$modelInformados){

                            $modelRadiInformadosNew = new RadiInformados;
                            $modelRadiInformadosNew->idRadiRadicado = $modelRadiRadicados->idRadiRadicado;
                            $modelRadiInformadosNew->idUser = $idUser;
                            $modelRadiInformadosNew->creacionRadiInformado = $valInformados['info_fech'];

                            if(!$modelRadiInformadosNew->save()){
                                echo '<pre>';
                                print_r($modelRadiInformadosNew->getErrors());
                                echo '</pre>';
                                echo ' <br> ------- <br>';
                            }
                        }
                    }

                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
            ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas parametrización de Expedientes, 
     **/
    public static function procesamientoDatosExpedientes(){
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);

        # Tablas Expedientes
        # Consultamos las diferentes tablas de Expedientes
        $Expedientes = $conexionOrfeo38->createCommand("select * from sgd_sexp_secexpedientes order by sgd_exp_numero asc");
        
        try {

            # Evalua e inserta en la tabla radicado 
            $resultExpedientes = $Expedientes->queryAll();
            if($resultExpedientes){
                foreach($resultExpedientes as $valExpedientes) {

                    // echo '<pre> $valExpedientes';
                    // print_r($valExpedientes);
                    // echo '</pre>';
                    // echo ' <br> ------- <br>';

                    $modelGdExpedientes = GdExpedientes::find()->where(['numeroGdExpediente' => trim($valExpedientes['sgd_exp_numero'])])->one();
                    
                    if(!$modelGdExpedientes){

                        $transaction = Yii::$app->db->beginTransaction();

                        // se valida el nombre del expediente en caso de ser vacio
                        if(strlen(trim($valExpedientes['sgd_sexp_parexp1'])) > 0){
                            $sgd_sexp_parexp1 = trim($valExpedientes['sgd_sexp_parexp1']);
                        }else{
                            $sgd_sexp_parexp1 = 'llego sin nombre del orfeo anterior';
                        }

                        // Buscamos el usuario con la homologación que se hizo
                        $userDetalle = UserDetalles::find()->where(['documento' => trim($valExpedientes['usua_doc'])])->one();
                        if(isset($userDetalle)){ 
                            $idUser = $userDetalle->idUser; 
                            $idDependencia = $userDetalle->user->idGdTrdDependencia; 
                        }
                        else{
                            $user = User::findOne(['username' => Yii::$app->params['userNameMigracion']]);
                            $idUser = $user->id;
                            $idDependencia = $user->idGdTrdDependencia; 
                        }

                        // Buscamos el valor de la TRD con la homologación que llega del expediente
                        $modelGdSeries = GdTrdSeries::findOne(['codigoGdTrdSerie' => str_pad($valExpedientes['sgd_srd_codigo'], 2, '0', STR_PAD_LEFT)]);
                        if($modelGdSeries){ $idGdTrdSerie = $modelGdSeries->idGdTrdSerie; }
                        else{ $idGdTrdSerie = ngConfigs::findOne(['name' =>  'NrrSerieExpediente'])->value; }

                        $modelGdSubseries = GdTrdSubseries::find()->where(['codigoGdTrdSubserie' => str_pad($valExpedientes['sgd_sbrd_codigo'], 2, '0', STR_PAD_LEFT), 'idGdTrdSerie' => $idGdTrdSerie])->one();
                        if($modelGdSubseries){ $idGdTrdSubserie = $modelGdSubseries->idGdTrdSubserie; }
                        else{ 
                            $idGdTrdSubserie = ngConfigs::findOne(['name' =>  'NrrSubserieExpediente'])->value; 
                            $modelGdSubseries = GdTrdSubseries::find()->where(['idGdTrdSubserie' => $idGdTrdSubserie])->one();
                        }

                        // Se calcula los tiempos de retención para aplicar al expediente
                        $gdExpTiempoRetencion = ExpedientesController::gdExpTiempoRetencion($idGdTrdSerie, $idGdTrdSubserie, $idDependencia);
                        if(!$gdExpTiempoRetencion){
                            $tiempoGestionGdExpedientes = date("Y-m-d H:i", strtotime(date("Y-m-d H:i") . "+{$modelGdSubseries->tiempoGestionGdTrdSubserie} year"));
                            $tiempoCentralGdExpedientes = date("Y-m-d H:i", strtotime(date("Y-m-d H:i") . "+{$modelGdSubseries->tiempoCentralGdTrdSubserie} year"));
                        }else{
                            $tiempoGestionGdExpedientes = $gdExpTiempoRetencion['tiempoGestionGdExpedientes'];
                            $tiempoCentralGdExpedientes = $gdExpTiempoRetencion['tiempoCentralGdExpedientes'];
                        }

                        $modelGdExpedientesNew = new GdExpedientes;
                        $modelGdExpedientesNew->idUser = $idUser;
                        $modelGdExpedientesNew->idGdTrdSerie = $idGdTrdSerie;
                        $modelGdExpedientesNew->idGdTrdSubserie = $idGdTrdSubserie;
                        $modelGdExpedientesNew->nombreGdExpediente = trim($valExpedientes['sgd_exp_numero']).' - '.$sgd_sexp_parexp1;
                        $modelGdExpedientesNew->idGdTrdDependencia = $idDependencia;
                        $modelGdExpedientesNew->numeroGdExpediente = trim($valExpedientes['sgd_exp_numero']);
                        $modelGdExpedientesNew->creacionGdExpediente = $valExpedientes['sgd_sexp_fech'];
                        $modelGdExpedientesNew->numeracionGdExpediente = $valExpedientes['sgd_sexp_secuencia'];
                        $modelGdExpedientesNew->fechaProcesoGdExpediente = $valExpedientes['sgd_sexp_fech'];
                        $modelGdExpedientesNew->descripcionGdExpediente  = $sgd_sexp_parexp1;
                        $modelGdExpedientesNew->tiempoGestionGdExpedientes = $tiempoGestionGdExpedientes;
                        $modelGdExpedientesNew->tiempoCentralGdExpedientes = $tiempoCentralGdExpedientes;
                        $modelGdExpedientesNew->estadoGdExpediente = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                        $modelGdExpedientesNew->existeFisicamenteGdExpediente = 0;

                        if(!$modelGdExpedientesNew->save()){
                            $transaction->rollBack();
                            echo '<pre>';
                            print_r($modelGdExpedientesNew->getErrors());
                            echo '</pre>';
                            echo ' <br> ------- <br>';
                        }

                        $transaction->commit();
                        $idGdExpediente = $modelGdExpedientesNew->idGdExpediente;
                    }
                    else{
                        $idGdExpediente = $modelGdExpedientes->idGdExpediente;
                    }

                    if($valExpedientes['sgd_sexp_ano'] != '2008'){

                        # Tablas sgd_exp_expediente
                        # Consultamos las diferentes tablas de sgd_exp_expediente
                        // se va a insertar la información del radicado con el expediente
                        $sgdExpExpediente = $conexionOrfeo38->createCommand("select * from sgd_exp_expediente where sgd_exp_numero='".trim($valExpedientes['sgd_exp_numero'])."' order by sgd_exp_numero asc");
                        $resultsgdExpExpediente = $sgdExpExpediente->queryAll();
                        if($resultsgdExpExpediente){
                            foreach($resultsgdExpExpediente as $valsgdExpExpediente) {

                                $transaction = Yii::$app->db->beginTransaction();

                                // consultamos el radicado que llega del expediente del orfeo anterior para procesarlo
                                $modelRadiRadicados = RadiRadicados::find()->where(['numeroRadiRadicado' => trim($valsgdExpExpediente['radi_nume_radi'])])->one();
                                if($modelRadiRadicados){

                                    $modelGdExpedientesInclusion = new GdExpedientesInclusion;
                                    $modelGdExpedientesInclusion->idRadiRadicado = $modelRadiRadicados->idRadiRadicado;
                                    $modelGdExpedientesInclusion->creacionGdExpedienteInclusion = $valsgdExpExpediente['sgd_exp_fech'];
                                    $modelGdExpedientesInclusion->estadoGdExpedienteInclusion = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                                    $modelGdExpedientesInclusion->idGdExpediente = $idGdExpediente;

                                    if(!$modelGdExpedientesInclusion->save()){
                                        $transaction->rollBack();
                                        echo '<pre>';
                                        print_r($modelGdExpedientesInclusion->getErrors());
                                        echo '</pre>';
                                        echo ' <br> ------- <br>';
                                    }
                                }

                                $transaction->commit();
                            }
                        }     
                    }
                                   
                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
            ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas parametrización de prestamos
    **/
    public static function procesamientoDatosPrestamos(){

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);

        # Tablas prestamo
        # Consultamos las diferentes tablas de prestamo
        $prestamo = $conexionOrfeo38->createCommand("select * from prestamo order by pres_id asc");
        
        try {
    
            # Evalua e inserta en la tabla prestamo 
            $resultPrestamo = $prestamo->queryAll();
            if($resultPrestamo){
                foreach($resultPrestamo as $valPrestamo) {

                    // Consultamos el radicado, si existe se inserta en prestamos documentales
                    $modelRadicado = RadiRadicados::findOne(['numeroRadiRadicado' => $valPrestamo['radi_nume_radi']]);
                    if($modelRadicado){

                        // $transaction = Yii::$app->db->beginTransaction();

                        $gaPrestamos = GaPrestamos::findOne(['homologacionPresId' => $valPrestamo['pres_id']]);                      
                        if(!$gaPrestamos){

                            // Buscamos el usuario con la homologación que se hizo
                            $userDetalle = User::findOne(['username' => strtolower(trim($valPrestamo['usua_login_actu']))]);
                            if(isset($userDetalle)){ 
                                $idUser = $userDetalle->id; 
                                $idDependencia = $userDetalle->idGdTrdDependencia; 
                            }
                            else{
                                $user = User::findOne(['username' => Yii::$app->params['userNameMigracion']]);
                                $idUser = $user->id;
                                $idDependencia = $user->idGdTrdDependencia; 
                            }

                            // Aqui se debe consultar con el id radicado la tabla inclusión expediente, y ese id el que se inserte
                            // en la tabla de prestamos de orfeo Ng
                            $modelInclExpediente = GdExpedientesInclusion::findOne(['idRadiRadicado' => $modelRadicado->idRadiRadicado]);
                            if($modelInclExpediente){ $idGdExpedienteInclusion = $modelInclExpediente->idGdExpedienteInclusion; }
                            else{
                                $modelExp = GdExpedientes::findOne(['numeroGdExpediente' => '2000000000000001E']);
                                $modelInclExpedienteNew = new GdExpedientesInclusion;
                                $modelInclExpedienteNew->idRadiRadicado = $modelRadicado->idRadiRadicado;
                                $modelInclExpedienteNew->creacionGdExpedienteInclusion = $valPrestamo['pres_fech_pedi'];
                                $modelInclExpedienteNew->estadoGdExpedienteInclusion = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                                $modelInclExpedienteNew->idGdExpediente = $modelExp->idGdExpediente;
                                $modelInclExpedienteNew->save();

                                $idGdExpedienteInclusion = $modelInclExpedienteNew->idGdExpedienteInclusion;
                                
                            }

                            // se valida el nombre del expediente en caso de ser vacio
                            if(strlen(trim($valPrestamo['pres_desc'])) > 0){ $pres_desc = trim($valPrestamo['pres_desc']); }
                            else{ $pres_desc = 'llego sin descripción del prestamo del orfeo anterior'; }

                            // se valida el estado de los prestamos documentales
                            if($valPrestamo['pres_estado'] == 1){
                                $pres_estado = CgEstados::getCodigoEstado('statusTodoText', 'SolicitudPrestamo');
                            }
                            elseif($valPrestamo['pres_estado'] == 3){
                                $pres_estado = CgEstados::getCodigoEstado('statusTodoText', 'PrestamoDevuelto');
                            }
                            elseif($valPrestamo['pres_estado'] == 5){
                                $pres_estado = CgEstados::getCodigoEstado('statusTodoText', 'PrestamoAprobado');
                            }
                            elseif($valPrestamo['pres_estado'] == 4){
                                $pres_estado = CgEstados::getCodigoEstado('statusTodoText', 'PrestamoCancelado');
                            }
                            else{
                                $pres_estado = CgEstados::getCodigoEstado('statusTodoText', 'SolicitudPrestamo');
                            }

                            $modelPrestamosNew = new GaPrestamos;
                            $modelPrestamosNew->idGdExpedienteInclusion = $idGdExpedienteInclusion;
                            $modelPrestamosNew->idUser = $idUser;                       
                            $modelPrestamosNew->estadoGaPrestamo = $pres_estado;
                            $modelPrestamosNew->idGdTrdDependencia = $idDependencia;
                            $modelPrestamosNew->homologacionPresId = $valPrestamo['pres_id'];
                            $modelPrestamosNew->creacionGaPrestamo = $valPrestamo['pres_fech_pedi'];
                            $modelPrestamosNew->observacionGaPrestamo = $pres_desc;
                            $modelPrestamosNew->fechaSolicitudGaPrestamo = $valPrestamo['pres_fech_pedi'];
                            $modelPrestamosNew->idTipoPrestamoGaPrestamo = CgEstados::getCodigoEstado('statusLoanTypeText', 'Préstamo Físico');
                            $modelPrestamosNew->idRequerimientoGaPrestamo = $valPrestamo['pres_requerimiento'];

                            if(!$modelPrestamosNew->save()){
                                echo '<pre>';
                                print_r($modelPrestamosNew->getErrors());
                                echo '</pre>';
                                echo ' <br> ------- <br>';
                            }

                            $idGaPrestamo = $modelPrestamosNew->idGaPrestamo;
                        }
                        else { $idGaPrestamo = $gaPrestamos->idGaPrestamo; }

                        $gaPrestamosHistori = GaHistoricoPrestamo::findOne(['idGaPrestamo' => $idGaPrestamo]);
                        if(!$gaPrestamosHistori){

                            $gaHistoricoPrestamoNew = new GaHistoricoPrestamo;
                            $gaHistoricoPrestamoNew->idGaPrestamo = $idGaPrestamo;
                            $gaHistoricoPrestamoNew->idUser = $idUser;
                            $gaHistoricoPrestamoNew->idGdTrdDependencia = $idDependencia;
                            $gaHistoricoPrestamoNew->fechaGaHistoricoPrestamo = $valPrestamo['pres_fech_pedi'];
                            $gaHistoricoPrestamoNew->observacionGaHistoricoPrestamo = $pres_desc;
                            $gaHistoricoPrestamoNew->creacionGaHistoricoPrestamo = $valPrestamo['pres_fech_pedi'];

                            if(!$gaHistoricoPrestamoNew->save()){
                                echo '<pre>';
                                print_r($gaHistoricoPrestamoNew->getErrors());
                                echo '</pre>';
                                echo ' <br> ------- <br>';
                            }
                        }                        
                    }

                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
            ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas parametrización de Regenvio
    **/
    public static function procesamientoDatosRegenvio(){

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);

        # Tablas Regenvio
        # Consultamos las diferentes tablas de Regenvio
        $Regenvio = $conexionOrfeo38->createCommand("select * from sgd_renv_regenvio order by id asc");
        
        try {
    
            # Evalua e inserta en la tabla Regenvio 
            $resultRegenvio = $Regenvio->queryAll();
            if($resultRegenvio){
                foreach($resultRegenvio as $valRegenvio) {

                    // Buscamos el radicado en el sistema y si existe se procesa
                    $modelRadicado = RadiRadicados::find()->where(['numeroRadiRadicado' => trim($valRegenvio['radi_nume_sal'])])->one();
                    if($modelRadicado){

                        // se valida el nombre del expediente en caso de ser vacio
                        if(strlen(trim($valRegenvio['sgd_renv_observa'])) > 0){ $sgd_renv_observa = trim($valRegenvio['sgd_renv_observa']); }
                        else{ $sgd_renv_observa = 'llego sin descripción del envio de orfeo anterior'; }

                        // Buscamos el usuario con la homologación que se hizo
                        $userDetalle = UserDetalles::find()->where(['documento' => trim($valRegenvio['usua_doc'])])->one();
                        if(isset($userDetalle)){ 
                            $idUser = $userDetalle->idUser; 
                            $idDependencia = $userDetalle->user->idGdTrdDependencia; 
                        }
                        else{
                            $user = User::findOne(['username' => Yii::$app->params['userNameMigracion']]);
                            $idUser = $user->id;
                            $idDependencia = $user->idGdTrdDependencia; 
                        }

                        // Obtenemos el nombre de la regional
                        $regional = CgRegionales::findOne(['nombreCgRegional' => ngConfigs::findOne(['name' => 'ConfigRegionDefecto'])->value]);

                        $radiEnviosNew = new RadiEnvios;
                        $radiEnviosNew->idCgProveedores = 1;
                        $radiEnviosNew->idRadiRadicado = $modelRadicado->idRadiRadicado;
                        $radiEnviosNew->idUser = $idUser;
                        $radiEnviosNew->observacionRadiEnvio = $sgd_renv_observa;
                        $radiEnviosNew->idCgRegional = $regional->idCgRegional;
                        $radiEnviosNew->idCgEnvioServicio = 5;
                        $radiEnviosNew->estadoRadiEnvio = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                        $radiEnviosNew->creacionRadiEnvio = $valRegenvio['sgd_renv_fech'];
                        $radiEnviosNew->homologacionIdEnvios = $valRegenvio['id'];

                        if(!$radiEnviosNew->save()){
                            echo '<pre>';
                            print_r($radiEnviosNew->getErrors());
                            echo '</pre>';
                            echo ' <br> ------- <br>';
                        }
                    }
                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
            ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas parametrización de sgd_anu_anulados
    **/
    public static function procesamientoDatosAnulados(){

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);

        # Tablas sgd_anu_anulados
        # Consultamos las diferentes tablas de sgd_anu_anulados
        $sgd_anu_anulados = $conexionOrfeo38->createCommand("select * from sgd_anu_anulados order by sgd_anu_id asc");
        
        try {
    
            # Evalua e inserta en la tabla sgd_anu_anulados 
            $resultsgd_anu_anulados = $sgd_anu_anulados->queryAll();
            if($resultsgd_anu_anulados){
                foreach($resultsgd_anu_anulados as $valAnulado) {

                    // Buscamos el radicado en el sistema y si existe se procesa
                    $modelRadiRadicados = RadiRadicados::find()->where(['numeroRadiRadicado' => trim($valAnulado['radi_nume_radi'])])->one();
                    if($modelRadiRadicados){                        

                        // se valida el nombre del expediente en caso de ser vacio
                        if(strlen(trim($valAnulado['sgd_anu_desc'])) > 0){ $sgd_anu_desc = trim($valAnulado['sgd_anu_desc']); }
                        else{ $sgd_anu_desc = 'llego sin descripción del envio de orfeo anterior'; }

                        // Buscamos el usuario con la homologación que se hizo
                        $userDetalle = UserDetalles::find()->where(['documento' => trim($valAnulado['usua_doc'])])->one();
                        if(isset($userDetalle)){ 
                            $idUser = $userDetalle->idUser; 
                            $idDependencia = $userDetalle->user->idGdTrdDependencia; 
                        }
                        else{
                            $user = User::findOne(['username' => Yii::$app->params['userNameMigracion']]);
                            $idUser = $user->id;
                            $idDependencia = $user->idGdTrdDependencia; 
                        }

                        $RadiRadicadoAnuladosNew = new RadiRadicadoAnulado;
                        $RadiRadicadoAnuladosNew->idRadicado = $modelRadiRadicados->idRadiRadicado;
                        $RadiRadicadoAnuladosNew->idResponsable = $idUser;
                        $RadiRadicadoAnuladosNew->observacionRadiRadicadoAnulado = $sgd_anu_desc;
                        $RadiRadicadoAnuladosNew->estadoRadiRadicadoAnulado = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                        $RadiRadicadoAnuladosNew->fechaRadiRadicadoAnulado = $valAnulado['sgd_anu_sol_fech'];
                        $RadiRadicadoAnuladosNew->creacionRadiRadicadoAnulado = $valAnulado['sgd_anu_sol_fech'];
                        $RadiRadicadoAnuladosNew->rutaActaRadiRadicadoAnulado = $valAnulado['sgd_anu_path_acta'];
                        $RadiRadicadoAnuladosNew->idEstado = 2;
                        $RadiRadicadoAnuladosNew->homologacionIdAnulado = $valAnulado['sgd_anu_id'];

                        if(!$RadiRadicadoAnuladosNew->save()){
                            echo '<pre>';
                            print_r($RadiRadicadoAnuladosNew->getErrors());
                            echo '</pre>';
                            echo ' <br> ------- <br>';
                        }
                    }
                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
            ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas parametrización de sgd_agen_agendados
    **/
    public static function procesamientoDatosAgendados(){

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);

        # Tablas sgd_agen_agendados
        # Consultamos las diferentes tablas de sgd_agen_agendados
        $sgd_agen_agendados = $conexionOrfeo38->createCommand("select * from sgd_agen_agendados order by id asc");
        
        try {
    
            # Evalua e inserta en la tabla sgd_anu_anulados 
            $resultsgd_agen_agendados = $sgd_agen_agendados->queryAll();
            if($resultsgd_agen_agendados){
                foreach($resultsgd_agen_agendados as $valAgendados) {

                    // Buscamos el radicado en el sistema y si existe se procesa
                    $modelRadiRadicados = RadiRadicados::find()->where(['numeroRadiRadicado' => trim($valAgendados['radi_nume_radi'])])->one();

                    if($modelRadiRadicados){                        

                        // se valida el nombre del expediente en caso de ser vacio
                        if(strlen(trim($valAgendados['sgd_agen_observacion'])) > 0){ $sgd_agen_observacion = trim($valAgendados['sgd_agen_observacion']); }
                        else{ $sgd_agen_observacion = 'llego sin descripción del envio de orfeo anterior'; }

                        // Buscamos el usuario con la homologación que se hizo
                        $userDetalle = UserDetalles::find()->where(['documento' => trim($valAgendados['usua_doc'])])->one();
                        if(isset($userDetalle)){ 
                            $idUser = $userDetalle->idUser; 
                            $idDependencia = $userDetalle->user->idGdTrdDependencia; 
                        }
                        else{
                            $user = User::findOne(['username' => Yii::$app->params['userNameMigracion']]);
                            $idUser = $user->id;
                            $idDependencia = $user->idGdTrdDependencia; 
                        }

                        $RadiAgendaRadicadosNew = new RadiAgendaRadicados;
                        $RadiAgendaRadicadosNew->idRadiRadicado = $modelRadiRadicados->idRadiRadicado;
                        $RadiAgendaRadicadosNew->descripcionRadiAgenda = $sgd_agen_observacion;
                        $RadiAgendaRadicadosNew->estadoRadiAgenda = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                        $RadiAgendaRadicadosNew->fechaProgramadaRadiAgenda = $valAgendados['sgd_agen_fechplazo'];

                        if(!$RadiAgendaRadicadosNew->save()){
                            echo '<pre>';
                            print_r($RadiAgendaRadicadosNew->getErrors());
                            echo '</pre>';
                            echo ' <br> ------- <br>';
                        }
                    }
                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
            ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /** 
     * Procesa migración de tablas parametrización de sgd_auditoria
    **/
    public static function procesamientoDatosAuditoria(){

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        # Establecemos conexión con la base de datos de la cual sale la información
        $conexionOrfeo38 = HelperOtherConnectionsDb::otherConnectionsDB(Yii::$app->params['nombreCgGeneralBasesDatos']['orfeoAntiguo']);

        # Tablas sgd_auditoria
        # Consultamos las diferentes tablas de sgd_auditoria
        $sgd_auditoria = $conexionOrfeo38->createCommand("select * from sgd_auditoria order by fecha asc offset 795625 ");
        
        try {
    
            # Evalua e inserta en la tabla sgd_auditoria 
            $resultsgd_auditoria = $sgd_auditoria->queryAll();
            if($resultsgd_auditoria){
                foreach($resultsgd_auditoria as $valAuditoria) {

                    // echo '<pre> valAuditoria ';
                    // print_r($valAuditoria);
                    // echo '</pre>';

                    // echo '----------- '.strlen(trim($valAuditoria['usua_doc'])).' <br>';

                    // Buscamos el usuario con la homologación que se hizo
                    if(strlen(trim($valAuditoria['usua_doc'])) > 0 && $valAuditoria['usua_doc'] != '9999'){ 
                        $userDetalle = UserDetalles::find()->where(['documento' => trim($valAuditoria['usua_doc'])])->one();
                        if(isset($userDetalle)){ 
                            $idUser = $userDetalle->idUser; 
                            $userNameLog = $userDetalle->user->username; 
                            $idDependencia = $userDetalle->user->idGdTrdDependencia; 
                        }
                        else{
                            $user = User::findOne(['username' => Yii::$app->params['userNameMigracion']]);
                            $idUser = $user->id;
                            $userNameLog = $user->username;
                            $idDependencia = $user->idGdTrdDependencia; 
                        }
                    }
                    else{
                        $user = User::findOne(['username' => Yii::$app->params['userNameMigracion']]);
                        $idUser = $user->id;
                        $userNameLog = $user->username;
                        $idDependencia = $user->idGdTrdDependencia; 
                    }
   
                    // echo ' <br> ------- idUser '.$idUser.' -- idDependencia '.$idDependencia.' --  $userNameLog '.$userNameLog.'<br>';
                    $explodeFecha = explode('>', $valAuditoria['isql']);

                    // se valida la observación que llega para pasarla en la trasabilidad
                    if(strlen(trim($explodeFecha[1])) > 0){
                        $isql = trim(preg_replace('/\s+/', ' ', $explodeFecha[1]));
                    }else{
                        $isql = 'no llego información del orfeo anterior';
                    }

                    // echo ' <br> ------- $isql '.$isql.'<br>';
                    if(strlen(trim($valAuditoria['tabla'])) > 0){ $moduloLog = $valAuditoria['tabla']; }
                    else { $moduloLog = 'no llego modulo desde Orfeo Anterior'; }

                    $logNew = new Log;
                    $logNew->idUser = $idUser;
                    $logNew->userNameLog = $userNameLog;
                    $logNew->ipLog = $valAuditoria['ip'];
                    $logNew->eventoLog = 'Evento que llego desde Orfeo Anterior';
                    $logNew->moduloLog =  $moduloLog;
                    $logNew->despuesLog = $isql;
                    $logNew->fechaLog = $explodeFecha[0];
                    $logNew->antesLog = '--';

                    // echo '<pre> logNew ';
                    // print_r($logNew);
                    // echo '</pre>';

                    if(!$logNew->save()){
                        echo '<pre>';
                        print_r($logNew->getErrors());
                        echo '</pre>';
                        echo ' <br> ------- <br>';
                    }
                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'todo funciono',
                'data' => [],
                'status' => 200
            ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Throwable $th) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[2],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

}
