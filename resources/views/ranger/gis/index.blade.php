@extends('layouts.app')

@section('title', 'Peta Tugas')

@section('content')
    <x-gis-map-workspace
        title="Peta Tugas"
        subtitle="Rute, checkpoint, dan insiden yang ditugaskan kepada Anda"
        :data-url="route('ranger.gis.data')"
        :initial-data="$initialData"
        :incident-types="$incidentTypes"
        :case-statuses="$caseStatuses"
        :selected-type-id="$selectedTypeId"
        :selected-status-id="$selectedStatusId"
        :selected-period="$selectedPeriod"
        :show-heatmap-toggle="false"
        scope-note="Anda hanya melihat data patroli, checkpoint, dan insiden yang ditugaskan kepada Anda."
    />
@endsection
