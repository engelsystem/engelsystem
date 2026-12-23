<?php

namespace Engelsystem;

use Engelsystem\Helpers\Carbon;

/**
 * BO Class that stores all parameters used to filter shifts for users.
 *
 * @author msquare
 */
class ShiftsFilter
{
    /**
     * Shift is completely full.
     */
    public const FILLED_FILLED = 1;

    /**
     * Shift has some free slots.
     */
    public const FILLED_FREE = 0;

    /**
     * Has the user "user shifts admin" privilege?
     *
     * @var boolean
     */
    private $userShiftsAdmin;

    /** @var int[] */
    private $filled;

    /** @var int[] */
    private $locations = [];

    /** @var int[] */
    private $types = [];

    /** Select all locations, just as if $locations contains all */
    private bool $allLocations = true;

    /** Select all own angel types in addition to $types */
    private bool $ownTypes = true;

    /** @var int unix timestamp */
    private $startTime = null;

    /** @var int unix timestamp */
    private $endTime = null;

    /**
     * ShiftsFilter constructor.
     *
     * @param bool  $showFilledShifts
     * @param int[] $allLocationIds Reference for the `allLocations` filter type
     * @param int[] $ownTypeIds Reference for the `ownTypes` filter type
     * @param int[] $includedTags
     * @param int[] $excludedTags
     */
    public function __construct(
        $showFilledShifts = false,
        private $allLocationIds = [],
        private $ownTypeIds = [],
        private array $includedTags = [],
        private array $excludedTags = []
    ) {
        $this->filled = [
            ShiftsFilter::FILLED_FREE,
        ];

        if ($showFilledShifts) {
            $this->filled[] = ShiftsFilter::FILLED_FILLED;
        }
    }

    /**
     * @return array
     */
    public function sessionExport()
    {
        return [
            'userShiftsAdmin' => $this->userShiftsAdmin,
            'filled'          => $this->filled,
            'locations'       => $this->getLocations(),
            'types'           => $this->getTypes(),
            'allLocations'    => $this->allLocations,
            'ownTypes'        => $this->ownTypes,
            'startTime'       => $this->startTime,
            'endTime'         => $this->endTime,
            'includedTags'    => $this->includedTags,
            'excludedTags'    => $this->excludedTags,
        ];
    }

    /**
     * @param array $data
     */
    public function sessionImport($data)
    {
        $this->userShiftsAdmin = $data['userShiftsAdmin'] ?? false;
        $this->filled = $data['filled'] ?? [];
        $this->locations = $data['locations'] ?? [];
        $this->types = $data['types'] ?? [];
        $this->allLocations = $data['allLocations'] ?? false;
        $this->ownTypes = $data['ownTypes'] ?? false;
        $this->startTime = $data['startTime'] ?? null;
        $this->endTime = $data['endTime'] ?? null;
        $this->includedTags = $data['includedTags'] ?? [];
        $this->excludedTags = $data['excludedTags'] ?? [];
    }

    /**
     * @return Carbon
     */
    public function getStart()
    {
        return Carbon::createFromTimestamp($this->startTime, Carbon::now()->timezone);
    }

    /**
     * @return int unix timestamp
     */
    public function getStartTime()
    {
        return $this->startTime;
    }

    /**
     * @param int $startTime unix timestamp
     */
    public function setStartTime($startTime)
    {
        $this->startTime = $startTime ?: Carbon::now()->startOfDay()->timestamp;
    }

    /**
     * @return Carbon
     */
    public function getEnd()
    {
        return Carbon::createFromTimestamp($this->endTime, Carbon::now()->timezone);
    }

    /**
     * @return int unix timestamp
     */
    public function getEndTime()
    {
        return $this->endTime;
    }

    /**
     * @param int $endTime unix timestamp
     */
    public function setEndTime($endTime)
    {
        $filterMaxDuration = config('filter_max_duration') * 60 * 60;
        if ($filterMaxDuration && ($endTime - $this->startTime > $filterMaxDuration)) {
            $endTime = $this->startTime + $filterMaxDuration;
        }

        $this->endTime = $endTime ?: Carbon::now()->endOfDay()->timestamp;
    }

    /**
     * @param int[] $includedTags
     * @param int[] $excludedTags
     */
    public function setTags(array $includedTags, array $excludedTags): void
    {
        $this->excludedTags = $excludedTags;
        $this->includedTags = $includedTags;
    }

    /**
     * @return int[]
     */
    public function getIncludedTags(): array
    {
        return $this->includedTags;
    }

    /**
     * @return int[]
     */
    public function getExcludedTags(): array
    {
        return $this->excludedTags;
    }

    /**
     * @return int[]
     */
    public function getTypes()
    {
        $types = $this->ownTypes
            ? array_unique(array_merge($this->types, $this->ownTypeIds))
            : $this->types;

        return $types ?: [0];
    }

    /**
     * @param int[] $types
     * @param int[] $knownOwnTypes Own angel types at the time of selection
     */
    public function setTypes($types, array $knownOwnTypes = [])
    {
        $this->types = $types;
        $this->ownTypes = $knownOwnTypes && !array_diff($knownOwnTypes, $types);
    }

    /**
     * @return int[]
     */
    public function getLocations()
    {
        return ($this->allLocations ? $this->allLocationIds : $this->locations) ?: [0];
    }

    /**
     * @param int[] $locations
     * @param int[] $knownLocations All locations at the time of selection
     */
    public function setLocations($locations, array $knownLocations = [])
    {
        $this->locations = $locations;
        $this->allLocations = $knownLocations && !array_diff($knownLocations, $locations);
    }

    /**
     * @param bool $userShiftsAdmin
     */
    public function setUserShiftsAdmin($userShiftsAdmin)
    {
        $this->userShiftsAdmin = $userShiftsAdmin;
    }

    /**
     * @return int[]
     */
    public function getFilled()
    {
        return $this->filled;
    }

    /**
     * @param int[] $filled
     */
    public function setFilled($filled)
    {
        $this->filled = $filled;
    }
}
