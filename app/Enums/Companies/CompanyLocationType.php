<?php

namespace App\Enums\Companies;

enum CompanyLocationType: string
{
    case Headquarters = 'headquarters';
    case RegionalOffice = 'regional_office';
    case Branch = 'branch';
    case Store = 'store';
    case Warehouse = 'warehouse';
    case Factory = 'factory';
    case Laboratory = 'laboratory';
    case ResearchCenter = 'research_center';
    case Coworking = 'coworking';
    case ServiceCenter = 'service_center';
    case DistributionCenter = 'distribution_center';
    case Restaurant = 'restaurant';
    case Hotel = 'hotel';
    case Other = 'other';
}
