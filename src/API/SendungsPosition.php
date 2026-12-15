<?php

namespace GoExpress\API;

class SendungsPosition
{
  /**
   * @var integer $AnzahlPackstuecke
   * @access public
   */
  public $AnzahlPackstuecke = null;

  /**
   * @var string $Gewicht
   * @access public
   */
  public $Gewicht = null;

  /**
   * @var string $Inhalt
   * @access public
   */
  public $Inhalt = null;

  /**
   * @param integer $AnzahlPackstuecke
   * @param float $Gewicht
   * @param string $Inhalt
   * @access public
   */
  public function __construct($AnzahlPackstuecke, $Gewicht, $Inhalt)
  {
    $this->AnzahlPackstuecke = $AnzahlPackstuecke;
    // GO! expects a decimal with a dot and at most 2 decimal places (e.g. 10.00)
    $this->Gewicht = sprintf('%.2F', (float)$Gewicht);
    $this->Inhalt = substr($Inhalt, 0, 40);
  }
}
