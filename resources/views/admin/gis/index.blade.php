@extends('layouts.app')

@section('title', 'Peta GIS')

@section('content')
    <x-gis-map-workspace
        title="Peta GIS"
        subtitle="Rute, checkpoint, insiden, dan peta risiko kawasan hutan Jawa Barat"
        :data-url="route('admin.gis.data')"
        :initial-data="$initialData"
        :incident-types="$incidentTypes"
        :case-statuses="$caseStatuses"
        :clusters="$clusters"
        :selected-type-id="$selectedTypeId"
        :selected-status-id="$selectedStatusId"
        :selected-cluster-id="$selectedClusterId"
        :selected-period="$selectedPeriod"
        :show-heatmap-toggle="true"
    />
@endsection
