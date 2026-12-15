<?php

namespace GoExpress\API;

class GOWebService extends \SoapClient
{
    /**
     * Public identifier for plugin
     *
     * @var integer
     * @todo Increase version number upon new release
     */
    const CLIENT_ID = 1015;

    /**
     * @var array $classmap The defined classes
     * @access private
     */
    private static $classmap = [
        'Abholadresse' => 'GoExpress\API\Abholadresse',
        'Abholdatum' => 'GoExpress\API\Abholdatum',
        'Empfaenger' => 'GoExpress\API\Empfaenger',
        'SendungsDaten' => 'GoExpress\API\SendungsDaten',
        'SendungsPosition' => 'GoExpress\API\SendungsPosition',
        'Sendung' => 'GoExpress\API\Sendung',
        'Position' => 'GoExpress\API\Position',
        'Barcodes' => 'GoExpress\API\Barcodes',
        'PDFs' => 'GoExpress\API\PDFs'
    ];

    /**
     * @param array $options A array of config values
     * @param string $mode The environment to use (DEMO|FINAL)
     * @access public
     */
    public function __construct(array $options = [], $mode = 'DEMO')
    {
        $wsdl = self::wsdlUrl((string)($options['wsdl'][$mode] ?? ''));
        unset($options['wsdl']);

        foreach (self::$classmap as $key => $value) {
            if (!isset($options['classmap'][$key])) {
                $options['classmap'][$key] = $value;
            }
        }

        if (isset($options['features']) === false) {
            $options['features'] = SOAP_USE_XSI_ARRAY_TYPE;
        }

        $options['features'] = SOAP_SINGLE_ELEMENT_ARRAYS | SOAP_USE_XSI_ARRAY_TYPE;
        $options['trace'] = 1;

        parent::__construct($wsdl, $options);
    }

    /**
     * Builds the WSDL address from the configured URL.
     * A URL that already points to a WSDL (e.g. https://soap.general-overnight.com/ws/soap.wsdl)
     * is used as is, the new endpoint .../ws/soap gets ".wsdl", otherwise "?wsdl" is appended (old ax4 endpoints).
     *
     * @param string $url
     * @return string
     */
    public static function wsdlUrl(string $url): string
    {
        $url = trim($url);
        if (stripos($url, 'wsdl') !== false) {
            return $url;
        }
        // New GO! interface: endpoint .../ws/soap, WSDL at .../ws/soap.wsdl
        if (preg_match('#/ws/soap/?$#i', $url)) {
            return rtrim($url, '/') . '.wsdl';
        }
        return $url . '?wsdl';
    }

    /**
     * @param SendungsDaten $parameters
     * @access public
     * @return Sendung
     */
    public function GOWebService_SendungsErstellung(SendungsDaten $parameters)
    {
        return $this->__soapCall('SendungsDaten', [$parameters]);
    }

    /**
     * @param PDFLabelAnfrage $parameters
     * @access public
     * @return Sendung
     */
    public function GOWebService_PDFLabel($parameters)
    {
        return $this->__soapCall('PDFLabel', [$parameters]);
    }
}
