<?php
/**
 * Zacatrus Events Event Card Block
 *
 * @category    Zacatrus
 * @package     Zacatrus_Events
 * @author      Zacatrus
 */

namespace Zaca\Events\Block;

use Zaca\Events\Api\Data\MeetInterface;
use Zaca\Events\Api\MeetRepositoryInterface;
use Zaca\Events\Model\LocationFactory;
use Zaca\Events\Api\RegistrationRepositoryInterface;
use Zaca\Events\Api\EventTypeRepositoryInterface;
use Zaca\Events\Api\ThemeRepositoryInterface;
use Zaca\Events\Helper\Calendar;
use Zaca\Events\Helper\Data as EventsHelper;
use Zaca\Events\Service\AttendanceCode;
use Zaca\Events\Api\Data\RegistrationInterface;
use Magento\Customer\Model\Session;
use Magento\Framework\Api\SearchCriteriaBuilderFactory;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

class EventCard extends Template
{
    /**
     * @var MeetInterface
     */
    protected $event;

    /**
     * @var LocationFactory
     */
    protected $locationFactory;

    /**
     * @var RegistrationRepositoryInterface
     */
    protected $registrationRepository;

    /**
     * @var Session
     */
    protected $customerSession;

    /**
     * @var SearchCriteriaBuilderFactory
     */
    protected $searchCriteriaBuilderFactory;

    /**
     * @var EventTypeRepositoryInterface
     */
    protected $eventTypeRepository;

    /**
     * @var ThemeRepositoryInterface
     */
    protected $themeRepository;

    /**
     * @var MeetRepositoryInterface
     */
    protected $meetRepository;

    /**
     * @var Calendar
     */
    protected $calendarHelper;

    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * @var TimezoneInterface
     */
    protected $timezone;

    /**
     * @var EventsHelper
     */
    protected $eventsHelper;

    /**
     * @var AttendanceCode
     */
    protected $attendanceCode;

    /**
     * @param Context $context
     * @param LocationFactory $locationFactory
     * @param RegistrationRepositoryInterface $registrationRepository
     * @param Session $customerSession
     * @param SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory
     * @param EventTypeRepositoryInterface $eventTypeRepository
     * @param ThemeRepositoryInterface $themeRepository
     * @param MeetRepositoryInterface $meetRepository
     * @param Calendar $calendarHelper
     * @param StoreManagerInterface $storeManager
     * @param TimezoneInterface $timezone
     * @param EventsHelper $eventsHelper
     * @param AttendanceCode $attendanceCode
     * @param array $data
     */
    public function __construct(
        Context $context,
        LocationFactory $locationFactory,
        RegistrationRepositoryInterface $registrationRepository,
        Session $customerSession,
        SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory,
        EventTypeRepositoryInterface $eventTypeRepository,
        ThemeRepositoryInterface $themeRepository,
        MeetRepositoryInterface $meetRepository,
        Calendar $calendarHelper,
        StoreManagerInterface $storeManager,
        TimezoneInterface $timezone,
        EventsHelper $eventsHelper,
        AttendanceCode $attendanceCode,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->locationFactory = $locationFactory;
        $this->registrationRepository = $registrationRepository;
        $this->customerSession = $customerSession;
        $this->searchCriteriaBuilderFactory = $searchCriteriaBuilderFactory;
        $this->eventTypeRepository = $eventTypeRepository;
        $this->themeRepository = $themeRepository;
        $this->meetRepository = $meetRepository;
        $this->calendarHelper = $calendarHelper;
        $this->storeManager = $storeManager;
        $this->timezone = $timezone;
        $this->eventsHelper = $eventsHelper;
        $this->attendanceCode = $attendanceCode;
    }

    /**
     * Set meet
     *
     * @param MeetInterface $event
     * @return $this
     */
    public function setEvent(MeetInterface $event)
    {
        $this->event = $event;
        return $this;
    }

    /**
     * Get meet
     *
     * @return MeetInterface|null
     */
    public function getEvent()
    {
        return $this->event;
    }

    /**
     * Get location name
     *
     * @return string
     */
    public function getStoreName()
    {
        if (!$this->event) {
            return '';
        }

        try {
            $location = $this->locationFactory->create()->load($this->event->getLocationId());
            if ($location->getId()) {
                $name = $location->getName();
                return $name;
            }
            return '';
        } catch (\Exception $e) {
            return '';
        }
    }

    /**
     * Format event date
     *
     * @param string $date UTC date string
     * @return string
     */
    public function formatEventDate($date)
    {
        // Convert UTC date to store timezone for display
        $store = $this->storeManager->getStore();
        $timezone = $this->timezone->getConfigTimezone(
            \Magento\Store\Model\ScopeInterface::SCOPE_STORE,
            $store->getCode()
        );
        $timezoneObj = new \DateTimeZone($timezone);
        
        // Parse UTC date and convert to store timezone
        $dateObj = new \DateTime($date, new \DateTimeZone('UTC'));
        $dateObj->setTimezone($timezoneObj);
        
        return $dateObj->format('d/m/Y H:i');
    }

    /**
     * Get event type label
     *
     * @return string
     */
    public function getEventTypeLabel()
    {
        if (!$this->event) {
            return '';
        }

        $meetTypeCode = $this->event->getMeetType();
        if (empty($meetTypeCode)) {
            return '';
        }

        try {
            $eventType = $this->eventTypeRepository->getByCode($meetTypeCode);
            return __($eventType->getName());
        } catch (\Exception $e) {
            // Fallback to code if event type not found
            return $meetTypeCode;
        }
    }

    /**
     * Get available slots
     *
     * @return int
     */
    public function getAvailableSlots()
    {
        if (!$this->event) {
            return 0;
        }

        $confirmed = $this->registrationRepository->getConfirmedAttendeeCountForMeet($this->event->getMeetId());
        return max(0, $this->event->getMaxSlots() - $confirmed);
    }

    /**
     * Get max attendees per registration for the current event (for frontend "number of people" selector)
     *
     * @return int
     */
    public function getMaxAttendeesPerRegistration(): int
    {
        if (!$this->event) {
            return 1;
        }
        $max = (int) $this->event->getMaxAttendeesPerRegistration();
        return $max >= 1 ? $max : 1;
    }

    /**
     * Get registration conditions text for the current event (plain text for display in modal)
     *
     * @return string
     */
    public function getRegistrationConditions(): string
    {
        if (!$this->event) {
            return '';
        }
        $value = $this->event->getRegistrationConditions();
        return $value !== null ? trim((string) $value) : '';
    }

    /**
     * Get slots display mode
     *
     * @return string
     */
    public function getSlotsDisplayMode(): string
    {
        return $this->eventsHelper->getSlotsDisplayMode();
    }

    /**
     * Format slots display based on configured mode
     *
     * @param int $availableSlots
     * @param int $maxSlots
     * @return string
     */
    public function formatSlotsDisplay(int $availableSlots, int $maxSlots): string
    {
        $mode = $this->getSlotsDisplayMode();
        
        switch ($mode) {
            case 'available':
                return (string) $availableSlots;
            case 'available_total':
            default:
                return $availableSlots . ' / ' . $maxSlots;
        }
    }

    /**
     * Get the current customer's registration for this card's meet, if any.
     * Prefers the precomputed map injected by EventList (avoids N+1).
     *
     * @return \Zaca\Events\Api\Data\RegistrationInterface|null
     */
    public function getMyRegistration()
    {
        if (!$this->event || !$this->customerSession->isLoggedIn()) {
            return null;
        }

        $meetId = (int) $this->event->getMeetId();
        $map = $this->getData('my_registrations_map');
        if (is_array($map)) {
            return $map[$meetId] ?? null;
        }

        // Fallback when the card is rendered outside of EventList
        try {
            $customerId = $this->customerSession->getCustomerId();
            $searchCriteriaBuilder = $this->searchCriteriaBuilderFactory->create();
            $collection = $this->registrationRepository->getList(
                $searchCriteriaBuilder
                    ->addFilter('meet_id', $meetId)
                    ->addFilter('customer_id', $customerId)
                    ->create()
            );
            if ($collection->getTotalCount() > 0) {
                $items = $collection->getItems();
                return reset($items);
            }
        } catch (\Exception $e) {
            // Fall through
        }
        return null;
    }

    /**
     * Check if customer is registered
     *
     * @return bool
     */
    public function isCustomerRegistered()
    {
        return $this->getMyRegistration() !== null;
    }

    /**
     * Get registration status
     *
     * @return string|null
     */
    public function getRegistrationStatus()
    {
        $registration = $this->getMyRegistration();
        return $registration ? $registration->getStatus() : null;
    }

    /**
     * Whether the "View QR" button should render in this card.
     * The QR URL is exposed only for the current customer's confirmed registration on this meet.
     *
     * @return bool
     */
    public function shouldShowQrButton()
    {
        return $this->customerSession->isLoggedIn() && $this->getQrCodeUrl() !== null;
    }

    /**
     * URL to the QR PNG controller for the current customer's confirmed registration on this meet.
     *
     * @return string|null
     */
    public function getQrCodeUrl()
    {
        $registration = $this->getMyRegistration();
        if (!$registration || $registration->getStatus() !== \Zaca\Events\Api\Data\RegistrationInterface::STATUS_CONFIRMED) {
            return null;
        }
        return $this->getUrl(
            $this->eventsHelper->getRoutePath() . '/index/qrcode',
            [
                '_query' => [
                    'registrationId' => $registration->getRegistrationId(),
                    'code' => $this->attendanceCode->forRegistrationId((int) $registration->getRegistrationId()),
                ],
                '_secure' => true,
            ]
        );
    }

    /**
     * Check if customer is logged in
     *
     * @return bool
     */
    public function isCustomerLoggedIn()
    {
        return $this->customerSession->isLoggedIn();
    }

    /**
     * Get registration URL
     *
     * @param int $meetId
     * @return string
     */
    public function getRegisterUrl($meetId)
    {
        $routePath = $this->eventsHelper->getRoutePath();
        return $this->getUrl($routePath . '/index/register', ['_query' => ['meetId' => $meetId]]);
    }

    /**
     * Get unregister URL
     *
     * @param int $meetId
     * @return string
     */
    public function getUnregisterUrl($meetId)
    {
        $routePath = $this->eventsHelper->getRoutePath();
        return $this->getUrl($routePath . '/index/unregister', ['_query' => ['meetId' => $meetId]]);
    }

    /**
     * Get login URL with return URL parameter
     *
     * @return string
     */
    public function getLoginUrlWithReturn()
    {
        $currentUrl = $this->_urlBuilder->getCurrentUrl();
        return $this->getUrl('customer/account/login', ['_query' => ['referer' => base64_encode($currentUrl)]]);
    }

    /**
     * Get event description with HTML allowed
     *
     * @return string
     */
    public function getDescriptionHtml()
    {
        if (!$this->event) {
            return '';
        }

        return $this->event->getDescription() ?: '';
    }

    /**
     * Check if event is recurring
     *
     * @return bool
     */
    public function isRecurring()
    {
        if (!$this->event) {
            return false;
        }

        return $this->event->getRecurrenceType() !== MeetInterface::RECURRENCE_TYPE_NONE;
    }

    /**
     * Get next occurrence date for recurring events
     *
     * @return string|null
     */
    public function getNextOccurrenceDate()
    {
        if (!$this->isRecurring() || !$this->event) {
            return null;
        }

        // Convert UTC dates to store timezone for calculations
        $store = $this->storeManager->getStore();
        $timezone = $this->timezone->getConfigTimezone(
            \Magento\Store\Model\ScopeInterface::SCOPE_STORE,
            $store->getCode()
        );
        $timezoneObj = new \DateTimeZone($timezone);
        
        $startDate = new \DateTime($this->event->getStartDate(), new \DateTimeZone('UTC'));
        $startDate->setTimezone($timezoneObj);
        
        $now = new \DateTime('now', $timezoneObj);
        $recurrenceType = $this->event->getRecurrenceType();

        // Calculate next occurrence
        $nextDate = clone $startDate;

        if ($recurrenceType === MeetInterface::RECURRENCE_TYPE_QUINCENAL) {
            // Biweekly (every 15 days)
            while ($nextDate <= $now) {
                $nextDate->modify('+15 days');
            }
        } elseif ($recurrenceType === MeetInterface::RECURRENCE_TYPE_SEMANAL) {
            // Weekly (every 7 days)
            while ($nextDate <= $now) {
                $nextDate->modify('+7 days');
            }
        } else {
            return null;
        }

        // Convert back to UTC for storage/formatting
        $nextDate->setTimezone(new \DateTimeZone('UTC'));
        return $nextDate->format('Y-m-d H:i:s');
    }

    /**
     * Short, lowercase recurrence label for the card chip ("quincenal" / "semanal" / '').
     *
     * @return string
     */
    public function getRecurrenceShortLabel(): string
    {
        if (!$this->isRecurring() || !$this->event) {
            return '';
        }
        $recurrenceType = $this->event->getRecurrenceType();
        if ($recurrenceType === MeetInterface::RECURRENCE_TYPE_QUINCENAL) {
            return (string) __('quincenal');
        }
        if ($recurrenceType === MeetInterface::RECURRENCE_TYPE_SEMANAL) {
            return (string) __('semanal');
        }
        return '';
    }

    /**
     * Availability badge data for the card. Mirrors the mockup logic:
     *  - <=0 → "Completo" / full
     *  - <=3 → "Últimas N plazas" / last
     *  - else → "Quedan N plazas" / available
     * Returns null when the configured slots display mode is 'none'.
     *
     * @return array{label:string,className:string}|null
     */
    public function getAvailabilityBadge(): ?array
    {
        if ($this->getSlotsDisplayMode() === 'none' || !$this->event) {
            return null;
        }
        $available = $this->getAvailableSlots();
        if ($available <= 0) {
            return ['label' => (string) __('Completo'), 'className' => 'full'];
        }
        if ($available <= 3) {
            return [
                'label' => (string) __('Últimas %1 plazas', $available),
                'className' => 'last',
            ];
        }
        return [
            'label' => (string) __('Quedan %1 plazas', $available),
            'className' => 'available',
        ];
    }

    /**
     * Short date label for the card: "vie, 15 may · 17:00" (uses next occurrence for recurring meets).
     *
     * @return string
     */
    public function getShortDateLabel(): string
    {
        if (!$this->event) {
            return '';
        }

        $store = $this->storeManager->getStore();
        $timezoneCode = $this->timezone->getConfigTimezone(
            \Magento\Store\Model\ScopeInterface::SCOPE_STORE,
            $store->getCode()
        );
        $timezoneObj = new \DateTimeZone($timezoneCode);

        $sourceUtc = $this->isRecurring()
            ? ($this->getNextOccurrenceDate() ?: $this->event->getStartDate())
            : $this->event->getStartDate();

        try {
            $dt = new \DateTime($sourceUtc, new \DateTimeZone('UTC'));
            $dt->setTimezone($timezoneObj);
        } catch (\Exception $e) {
            return '';
        }

        $datePart = '';
        if (class_exists('\IntlDateFormatter')) {
            $fmt = new \IntlDateFormatter(
                'es_ES',
                \IntlDateFormatter::NONE,
                \IntlDateFormatter::NONE,
                $timezoneCode,
                \IntlDateFormatter::GREGORIAN,
                'EEE, d MMM'
            );
            $formatted = $fmt->format($dt);
            if (is_string($formatted) && $formatted !== '') {
                $datePart = rtrim($formatted, '.');
            }
        }
        if ($datePart === '') {
            // Fallback without Intl
            $datePart = $dt->format('D, j M');
        }

        return $datePart . ' · ' . $dt->format('H:i');
    }

    /**
     * Get periodicity label
     *
     * @return string|null
     */
    public function getPeriodicityLabel()
    {
        if (!$this->isRecurring() || !$this->event) {
            return null;
        }

        $recurrenceType = $this->event->getRecurrenceType();

        if ($recurrenceType === MeetInterface::RECURRENCE_TYPE_QUINCENAL) {
            return __('Biweekly');
        } elseif ($recurrenceType === MeetInterface::RECURRENCE_TYPE_SEMANAL) {
            return __('Weekly');
        }

        return null;
    }

    /**
     * Whether registration is still allowed (until end of occurrence).
     *
     * @return bool
     */
    public function canRegisterForEvent(): bool
    {
        if (!$this->event) {
            return false;
        }

        $store = $this->storeManager->getStore();
        $timezoneCode = $this->timezone->getConfigTimezone(
            \Magento\Store\Model\ScopeInterface::SCOPE_STORE,
            $store->getCode()
        );
        $timezoneObj = new \DateTimeZone($timezoneCode);
        $now = new \DateTime('now', $timezoneObj);

        $occurrenceStart = null;
        if ($this->isRecurring()) {
            $nextStr = $this->getNextOccurrenceDate();
            if ($nextStr === null) {
                return false;
            }
            $occurrenceStart = new \DateTime($nextStr, new \DateTimeZone('UTC'));
            $occurrenceStart->setTimezone($timezoneObj);
        } else {
            $occurrenceStart = new \DateTime($this->event->getStartDate(), new \DateTimeZone('UTC'));
            $occurrenceStart->setTimezone($timezoneObj);
        }

        $durationMinutes = (int) $this->event->getDurationMinutes();
        $occurrenceEnd = clone $occurrenceStart;
        $occurrenceEnd->modify('+' . $durationMinutes . ' minutes');

        return $now < $occurrenceEnd;
    }

    /**
     * Format event date display (handles recurring events)
     *
     * @return string
     */
    public function getFormattedEventDate()
    {
        if (!$this->event) {
            return '';
        }

        if ($this->isRecurring()) {
            $nextDate = $this->getNextOccurrenceDate();
            $periodicity = $this->getPeriodicityLabel();
            
            if ($nextDate && $periodicity) {
                $formattedDate = $this->formatEventDate($nextDate);
                return $formattedDate . ' (' . $periodicity . ')';
            }
        }

        return $this->formatEventDate($this->event->getStartDate());
    }

    /**
     * Check if event has an end date to display
     *
     * @return bool
     */
    public function hasEndDate()
    {
        if (!$this->event) {
            return false;
        }

        // Only show end date for recurring events that have an end_date set
        return $this->isRecurring() && !empty($this->event->getEndDate());
    }

    /**
     * Get formatted end date for recurring events (date only, no time)
     *
     * @return string|null
     */
    public function getFormattedEventEndDate()
    {
        if (!$this->hasEndDate()) {
            return null;
        }

        // Convert UTC date to store timezone for display
        $store = $this->storeManager->getStore();
        $timezone = $this->timezone->getConfigTimezone(
            \Magento\Store\Model\ScopeInterface::SCOPE_STORE,
            $store->getCode()
        );
        $timezoneObj = new \DateTimeZone($timezone);
        
        // Parse UTC date and convert to store timezone
        $dateObj = new \DateTime($this->event->getEndDate(), new \DateTimeZone('UTC'));
        $dateObj->setTimezone($timezoneObj);
        
        // Return only date part (no time)
        return $dateObj->format('d/m/Y');
    }

    /**
     * Get day of the week for recurring events (based on start date)
     *
     * @return string|null
     */
    public function getRecurringDayOfWeek()
    {
        if (!$this->isRecurring() || !$this->event) {
            return null;
        }

        // Convert UTC date to store timezone for display
        $store = $this->storeManager->getStore();
        $timezone = $this->timezone->getConfigTimezone(
            \Magento\Store\Model\ScopeInterface::SCOPE_STORE,
            $store->getCode()
        );
        $timezoneObj = new \DateTimeZone($timezone);
        
        // Parse UTC date and convert to store timezone
        $dateObj = new \DateTime($this->event->getStartDate(), new \DateTimeZone('UTC'));
        $dateObj->setTimezone($timezoneObj);
        
        // Get day of week name (localized)
        $dayNumber = (int) $dateObj->format('w'); // 0 = Sunday, 6 = Saturday
        $days = [
            0 => __('Sunday'),
            1 => __('Monday'),
            2 => __('Tuesday'),
            3 => __('Wednesday'),
            4 => __('Thursday'),
            5 => __('Friday'),
            6 => __('Saturday')
        ];
        
        return $days[$dayNumber] ?? null;
    }

    /**
     * Get formatted next occurrence date for recurring events
     *
     * @return string|null
     */
    public function getFormattedNextOccurrenceDate()
    {
        if (!$this->isRecurring() || !$this->event) {
            return null;
        }

        $nextDate = $this->getNextOccurrenceDate();
        if (!$nextDate) {
            return null;
        }

        // getNextOccurrenceDate returns UTC date string, format it
        return $this->formatEventDate($nextDate);
    }

    /**
     * Get theme name for the event
     *
     * @return string|null
     */
    public function getThemeName()
    {
        if (!$this->event || !$this->event->getThemeId()) {
            return null;
        }

        try {
            $theme = $this->themeRepository->getById($this->event->getThemeId());
            return $theme->getName();
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Get event detail URL
     *
     * @param int $meetId
     * @return string
     */
    public function getEventViewUrl($meetId)
    {
        $routePath = $this->eventsHelper->getRoutePath();
        return $this->getUrl($routePath . '/index/view', ['id' => $meetId]);
    }

    /**
     * Get meet repository (for view template)
     *
     * @return MeetRepositoryInterface
     */
    public function getMeetRepository()
    {
        return $this->meetRepository;
    }

    /**
     * Get iCal download URL for current event
     *
     * @return string
     */
    public function getCalendarIcalUrl()
    {
        if (!$this->event) {
            return '';
        }
        return $this->calendarHelper->getIcalUrl($this->event->getMeetId());
    }

    /**
     * Get Google Calendar URL for current event
     *
     * @return string
     */
    public function getCalendarGoogleUrl()
    {
        if (!$this->event) {
            return '';
        }

        // Load location
        $location = null;
        try {
            $location = $this->locationFactory->create()->load($this->event->getLocationId());
            if (!$location->getId()) {
                $location = null;
            }
        } catch (\Exception $e) {
            $location = null;
        }

        return $this->calendarHelper->getGoogleCalendarUrl($this->event, $location);
    }

    /**
     * Check if calendar links should be shown
     * Only show for registered users with confirmed status
     *
     * @return bool
     */
    public function canShowCalendarLinks()
    {
        if (!$this->event || !$this->customerSession->isLoggedIn()) {
            return false;
        }

        $status = $this->getRegistrationStatus();
        return $status === RegistrationInterface::STATUS_CONFIRMED;
    }

    /**
     * Get update phone URL
     *
     * @param int $meetId
     * @return string
     */
    public function getUpdatePhoneUrl($meetId)
    {
        $routePath = $this->eventsHelper->getRoutePath();
        return $this->getUrl($routePath . '/index/updatephone', ['meetId' => $meetId]);
    }

    /**
     * Get route path for events
     *
     * @return string
     */
    public function getRoutePath()
    {
        return $this->eventsHelper->getRoutePath();
    }

    /**
     * Check if current registration has phone number
     *
     * @return bool
     */
    public function hasPhoneNumber()
    {
        $registration = $this->getMyRegistration();
        if (!$registration) {
            return false;
        }
        return !empty($registration->getPhoneNumber());
    }

    /**
     * Get full info URL for a meet
     *
     * @param MeetInterface|null $meet
     * @return string|null
     */
    public function getInfoUrl($meet = null)
    {
        if (!$meet) {
            $meet = $this->event;
        }
        
        if (!$meet) {
            return null;
        }

        $path = $meet->getInfoUrlPath();
        if (empty($path)) {
            return null;
        }

        // Get store base URL and construct full URL
        $baseUrl = $this->storeManager->getStore()->getBaseUrl();
        $path = ltrim($path, '/');
        
        return $baseUrl . $path;
    }

    /**
     * Check if meet has info URL
     *
     * @param MeetInterface|null $meet
     * @return bool
     */
    public function hasInfoUrl($meet = null)
    {
        if (!$meet) {
            $meet = $this->event;
        }
        
        if (!$meet) {
            return false;
        }

        $path = $meet->getInfoUrlPath();
        return !empty($path);
    }
}

