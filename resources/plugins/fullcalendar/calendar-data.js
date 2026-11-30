
if (document.getElementById('calendar')) {
    document.addEventListener('DOMContentLoaded', function() {
        var calendarEl = document.getElementById('calendar');
        var externalEventsEl = document.getElementById('external-events');

        if (externalEventsEl) {
            new FullCalendar.Draggable(externalEventsEl, {
                itemSelector: '.fc-event',
                eventData: function(eventEl) {
                    return {
                        title: eventEl.innerText.trim(),
                        classNames: [eventEl.getAttribute('data-event-classname')],
                        extendedProps: {
                            event_type: eventEl.getAttribute('data-event-type')
                        }
                    };
                }
            });
        }

        var calendar = new FullCalendar.Calendar(calendarEl, {
            headerToolbar: {
                start: 'today prev,next',
                center: 'title',
                end: 'dayGridMonth,dayGridWeek,dayGridDay'
            },
            initialView: 'dayGridMonth',
            events: calendarEl.dataset.eventsUrl,
            editable: false,
            droppable: Boolean(externalEventsEl),
            dateClick: function(info) {
                if (!calendarEl.dataset.createUrl) {
                    return;
                }

                window.location.assign(
                    calendarEl.dataset.createUrl + '?start=' + encodeURIComponent(info.dateStr)
                );
            },
            eventClick: function(info) {
                info.jsEvent.preventDefault();
                window.location.assign(info.event.url);
            },
            eventReceive: async function(info) {
                try {
                    var response = await fetch(calendarEl.dataset.saveUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': calendarEl.dataset.csrfToken
                        },
                        body: JSON.stringify({
                            title: info.event.title,
                            event_type: info.event.extendedProps.event_type,
                            start_at: info.event.startStr,
                            end_at: null,
                            all_day: true
                        })
                    });
                    var payload = await response.json();

                    if (!response.ok) {
                        var errors = Object.values(payload.errors || {}).flat();
                        throw new Error(errors.join('\n') || payload.message || 'The event could not be saved.');
                    }

                    info.event.remove();
                    calendar.addEvent(payload);
                } catch (error) {
                    info.event.remove();
                    console.error('Unable to save calendar event.', error);
                    window.alert(error.message || 'The event could not be saved.');
                }
            }
        });
        calendar.render();
    });
}

if (document.getElementById('calendar2')) {
    document.addEventListener('DOMContentLoaded', function() {
        var Draggable = FullCalendar.Draggable;

        // Initialize external events (the draggable ones)
        var containerEl = document.getElementById('external-events');
        new Draggable(containerEl, {
            itemSelector: '.fc-event',

            eventData: function (eventEl) {
                var className = eventEl.getAttribute('data-event-classname'); // Get the class name
                return {
                    title: eventEl.innerText.trim(),
                    classNames: [className], // Pass dynamic class name
                };
            }
        });
        
        var calendarEl = document.getElementById('calendar2');		
        var calendar = new FullCalendar.Calendar(calendarEl, {
            headerToolbar: {
                left: 'prev,next today',
                center: 'title',
                right: 'dayGridMonth,timeGridWeek,timeGridDay'
            },
          initialView: 'dayGridMonth', 
          events: [
            {
              title: 'New Year',
              className: 'badge badge-pink-transparent',
              backgroundColor: '#FFEDF6',
              textColor: '#FD3995',
              start: '2026-01-01',
              end: '2026-01-01',
            },
          ],
          
          headerToolbar: {
            start: 'today prev,next',
            end: 'dayGridMonth,dayGridWeek,dayGridDay',
            center: 'title'
          }, 
          eventClick: function(info) {
            // Open modal
            bootstrap.Modal.getOrCreateInstance(document.getElementById('event_modal')).show();
            
            // Populate modal with event details
            document.getElementById('eventTitle').innerText = info.event.title;
          },
          editable: true,
            droppable: true, // Enable drag and drop
            drop: function (info) {
                // If the event is dropped, do something here (optional)
                console.log('Event dropped');
            },
            eventReceive: function(info) {
                // When event is dropped on calendar
                console.log('Event added', info.event.title);
            }
        });		
        calendar.render();
    });			
}



if (document.getElementById('calendar1')) {

    document.addEventListener('DOMContentLoaded', function() {
        var todayDate = new Date();
        todayDate.setHours(0, 0, 0, 0);
        function fmt(d) { return d.toISOString().slice(0, 10); }
        var YM = todayDate.toISOString().slice(0, 7);
        var yesterday = new Date(todayDate); yesterday.setDate(yesterday.getDate() - 1);
        var YESTERDAY = fmt(yesterday);
        var TODAY = fmt(todayDate);
        var tomorrow = new Date(todayDate); tomorrow.setDate(tomorrow.getDate() + 1);
        var TOMORROW = fmt(tomorrow);

        var calendarEl = document.getElementById('calendar');
        var calendar = new FullCalendar.Calendar(calendarEl, {
            headerToolbar: {
                left: 'prev,next today',
                center: 'title',
                right: 'dayGridMonth,timeGridWeek,timeGridDay'
            },
            headerToolbar: {
                left: 'prev,next today',
                center: 'title',
                right: 'dayGridMonth,timeGridWeek,timeGridDay,listMonth'
            },

            height: 500,
            contentHeight: 580,
            aspectRatio: 3,  // see: https://fullcalendar.io/docs/aspectRatio


            views: {
                dayGridMonth: { buttonText: 'month' },
                timeGridWeek: { buttonText: 'week' },
                timeGridDay: { buttonText: 'day' }
            },

            initialView: 'dayGridMonth',
            initialDate: TODAY,

            editable: true,
            dayMaxEvents: true, // allow "more" link when too many events
            navLinks: true,
            events: [
                {
                    title: 'All Day Event',
                    start: new Date(Date.now() - 168000000).toJSON().slice(0, 10),
                    backgroundColor: '#FDE9ED'
                },
                {
                    id: 1000,
                    title: 'Repeating Event',
                    start: new Date(Date.now() - 338000000).toJSON().slice(0, 10) 
                },
                {
                    title: 'Meeting',
                    start: new Date(Date.now() - 338000000).toJSON().slice(0, 10)
                },
                {
                    title: 'Click for Google',
                    start: new Date(Date.now() + 68000000).toJSON().slice(0, 10),
                    className: "bg-secondary text-white" 
                }
            ]
        });

        calendar.render();
    });
}
