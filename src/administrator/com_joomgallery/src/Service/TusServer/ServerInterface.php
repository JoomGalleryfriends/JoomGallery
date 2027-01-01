<?php
/**
 * *********************************************************************************
 *    @package    com_joomgallery                                                 **
 *    @author     JoomGallery::ProjectTeam <team@joomgalleryfriends.net>          **
 *    @copyright  2008 - 2026  JoomGallery::ProjectTeam                           **
 *    @license    GNU General Public License version 3 or later                   **
 * *********************************************************************************
 */

namespace Joomgallery\Component\Joomgallery\Administrator\Service\TusServer;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

use Psr\Http\Message\ResponseInterface;

/**
 * TUS server Interface
 *
 * @since  4.0.0
 */
interface ServerInterface
{
  /**
   * Constructor
   *
   * @param  string   $directory   The directory to use for save the file
   * @param  string   $location    The uri to reach the TUS server
   * @param  bool     $debug       Switches debug mode - {@see Server::debugMode}
   *
   * @throws File
   * @access public
   */
  public function __construct(string $directory, string $location, bool $debug = false);

  /**
   * Process the client request
   *
   * @param   bool            $send  True to send the response, false to return the response
   *
   * @return  void|Response   void if send = true else Response object
   */
  public function process(bool $send = false);

  /**
   * Loads an upload into the object
   *
   * @param   string  $uuid  The uuid of the upload to load
   *
   * @return  bool    True on success, false otherwise
   */
  public function loadUpload(?string $uuid = null): bool;

  /**
   * Resolve the completed file of the authorized upload for the submitted target.
   *
   * @param   int  $catid    Submitted target category ID.
   * @param   int  $imageid  Image ID for a replacement, or 0 for a new image.
   *
   * @return  string  Path to the completed TUS upload file.
   *
   * @since  4.5.0
   */
  public function getCompletedUploadPath(int $catid, int $imageid): string;

  /**
   * Move the completed upload into an exclusively created processing directory.
   *
   * @param   string  $uuid       Server-issued upload identifier.
   * @param   int     $catid      Submitted target category ID.
   * @param   int     $imageid    Image ID for a replacement, or 0 for a new image.
   * @param   string  $extension  Validated lowercase image extension without a leading dot.
   *
   * @return  string  Path to the staged image file.
   *
   * @since  4.5.0
   */
  public function stageCompletedUpload(string $uuid, int $catid, int $imageid, string $extension): string;

  /**
   * Sets upload size limit
   *
   * @param int $value
   *
   * @return void
   */
  public function setAllowMaxSize(int $value);

  /**
   * Allows GET method (it means allow download uploaded files)
   *
   * @param bool $allow
   *
   * @return void
   */
  public function setAllowGetMethod($allow);

  /**
   * Sets the Access-Control-Allow-Origin header (CORS)
   *
   * @param  string  $domain  Domain to allow access from
   *
   * @return void
   */
  public function setAccessControlHeader(string $domain);

  /**
   * Get the location (uri) of the TUS server
   *
   * @return string
   */
  public function getLocation(): string;

  /**
   * Get real name of transferred file
   *
   * @return string  Real name of file
   */
  public function getRealFileName(): string;

  /**
   * Get a metaData value from property
   *
   * @param string $key    The key for which you want value
   * @param bool   $throw  True if exception should be thrown
   *
   * @return mixed The value for the id-key, false on failure
   *
   * @throws \Exception key is not defined in medatada
   */
  public function getMetaDataValue($key, $throw = false);
}
