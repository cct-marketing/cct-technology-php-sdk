<?php

namespace CCT\SDK\CampaignFlow\Data;

enum Category: string
{
    case DEFAULT = 'default';
    case REACTIVATE = 'reactivate';
    case SOLD = 'sold';
    case BRANDING = 'branding';
    case LEAD = 'lead';
    case PROJECT = 'project';
    case PROJECT_REACTIVATE = 'project-reactivate';
    case RECRUITMENT = 'recruitment';
    case RECRUITMENT_REACTIVATE = 'recruitment-reactivate';
    case LEAD_REACTIVATE = 'lead-reactivate';
    case CONVERTED_SOLD = 'converted-sold';
    case CONVERTED_BRANDING = 'converted-branding';
    case ADVERTISE_ABROAD = 'advertise-abroad';
    case ADS_APPROVAL = 'ads_approval';
    case CAMPAIGN_MANAGEMENT = 'campaign_management';
    case CLIENT_EDIT_FLOW = 'client_edit_flow';
    case UNKNOWN = 'unknown';
}
